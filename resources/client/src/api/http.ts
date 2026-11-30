export interface ApiResponse<T = Record<string, unknown>> {
  status: number;
  msg?: unknown;
  data: T;
  jwt?: string;
  [key: string]: unknown;
}

export class ApiError extends Error {
  constructor(
    public status: number,
    public payload: Partial<ApiResponse<unknown>>,
    public httpStatus = 200,
  ) {
    super(
      typeof payload.msg === "string" ? payload.msg : "请求未完成，请稍后再试",
    );
    this.name = "ApiError";
  }
}

export interface RequestOptions {
  method?: string;
  body?: unknown;
  query?: Record<string, unknown>;
  signal?: AbortSignal;
}

const tokenKey = "zjmf.client.bearer";
let bearer = "";
let identityEpoch = 0;
window.addEventListener("client:identity-changed", () => {
  identityEpoch++;
});
export function storedToken(): string {
  try {
    return sessionStorage.getItem(tokenKey) ?? "";
  } catch {
    return "";
  }
}
export function setBearer(token: string): void {
  bearer = token;
  try {
    if (token) sessionStorage.setItem(tokenKey, token);
    else sessionStorage.removeItem(tokenKey);
  } catch {
    /* Memory-only sessions remain usable. */
  }
}

export function queryString(query: Record<string, unknown>): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null) continue;
    if (Array.isArray(value))
      value.forEach((item) => params.append(`${key}[]`, String(item)));
    else params.set(key, String(value));
  }
  return params.toString();
}

/** All application calls remain same-origin; identity is never taken from a URL or cookie. */
export async function request<T = Record<string, unknown>>(
  path: string,
  options: RequestOptions = {},
): Promise<ApiResponse<T>> {
  const epoch = identityEpoch;
  if (!path.startsWith("/") || path.startsWith("//") || path.includes("\\"))
    throw new Error("Invalid API path");
  const query = options.query ? queryString(options.query) : "";
  const headers = new Headers({
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  });
  if (bearer) headers.set("Authorization", `Bearer ${bearer}`);
  const form = options.body instanceof FormData;
  if (options.body !== undefined && !form)
    headers.set("Content-Type", "application/json");
  const response = await fetch(
    `/v1/client${path}${query ? `${path.includes("?") ? "&" : "?"}${query}` : ""}`,
    {
      method: options.method ?? "GET",
      headers,
      credentials: "same-origin",
      signal: options.signal,
      body:
        options.body === undefined
          ? undefined
          : form
            ? (options.body as FormData)
            : JSON.stringify(options.body),
    },
  );
  let payload: ApiResponse<T>;
  try {
    payload = (await response.json()) as ApiResponse<T>;
  } catch {
    throw new ApiError(
      response.status || 502,
      { msg: "接口未返回有效 JSON，请稍后重试" },
      response.status,
    );
  }
  const status = Number(
    payload.status ?? (response.ok ? 200 : response.status),
  );
  if (epoch === identityEpoch && (status === 405 || response.status === 401)) {
    setBearer("");
    window.dispatchEvent(new Event("client:unauthenticated"));
  }
  if (!response.ok || ![200, 1001].includes(status))
    throw new ApiError(status, payload, response.status);
  if (
    epoch === identityEpoch &&
    path === "/commerce/cart" &&
    options.method !== "DELETE" &&
    payload.data &&
    typeof payload.data === "object"
  ) {
    window.dispatchEvent(
      new CustomEvent("client:cart-loaded", { detail: payload.data }),
    );
  } else if (
    epoch === identityEpoch &&
    path.startsWith("/commerce/cart/") &&
    options.method &&
    options.method !== "GET"
  ) {
    window.dispatchEvent(new Event("client:cart-changed"));
  } else if (
    epoch === identityEpoch &&
    path === "/commerce/cart" &&
    options.method === "DELETE"
  ) {
    window.dispatchEvent(new Event("client:cart-changed"));
  }
  return payload;
}

export function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : "操作失败，请重试";
}

/** Download private files with the same Bearer header, never by putting a JWT in a link. */
export async function downloadFile(
  path: string,
  filename = "download",
): Promise<void> {
  if (!path.startsWith("/") || path.startsWith("//") || path.includes("\\"))
    throw new Error("Invalid API path");
  const headers = new Headers({
    Accept: "application/octet-stream, application/json",
  });
  if (bearer) headers.set("Authorization", `Bearer ${bearer}`);
  const response = await fetch(`/v1/client${path}`, {
    headers,
    credentials: "same-origin",
  });
  if (response.headers.get("content-type")?.includes("application/json")) {
    const payload = (await response.json()) as ApiResponse<{
      redirect?: string;
    }>;
    if (payload.status === 200 && typeof payload.data?.redirect === "string") {
      const target = new URL(payload.data.redirect);
      if (!["http:", "https:"].includes(target.protocol))
        throw new Error("无效的下载地址");
      window.location.assign(target.href);
      return;
    }
    throw new ApiError(Number(payload.status), payload, response.status);
  }
  if (!response.ok)
    throw new ApiError(
      response.status,
      { msg: "下载失败，请重试" },
      response.status,
    );
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement("a");
  link.href = url;
  link.download = filename.replace(/[\\/\r\n\x00-\x1f]/g, "_");
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}
