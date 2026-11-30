export interface ConsoleLink {
  url: string;
  label: string;
  download: boolean;
}

function record(value: unknown): Record<string, unknown> {
  return value !== null && typeof value === "object" && !Array.isArray(value)
    ? (value as Record<string, unknown>)
    : {};
}

/** Keep encoded console credentials intact; only HTTP(S) pages can become links. */
export function consolePageUrl(value: unknown): string {
  if (
    typeof value !== "string" ||
    !value ||
    /[\\\u0000-\u0020\u007f]/.test(value) ||
    value.startsWith("//")
  )
    return "";
  try {
    const url = new URL(value, window.location.origin);
    if (
      (!value.startsWith("/") && !/^https?:\/\//i.test(value)) ||
      !["http:", "https:"].includes(url.protocol) ||
      url.username ||
      url.password
    )
      return "";
    return value.startsWith("/") ? value : url.href;
  } catch {
    return "";
  }
}

function socketUrl(value: string): string {
  if (/[\\\u0000-\u0020\u007f]/.test(value)) return "";
  try {
    const socket = new URL(value);
    return ["ws:", "wss:"].includes(socket.protocol) &&
      !socket.username &&
      !socket.password &&
      !socket.hash
      ? socket.href
      : "";
  } catch {
    return "";
  }
}

export function consoleLaunch(
  action: string,
  response: unknown,
  hostId: number,
): ConsoleLink | null {
  const result = record(response),
    data = record(result.data);
  if (action === "kvm" || action === "ikvm") {
    const name = result.name ?? data.name,
      token = result.token ?? data.token;
    if (
      typeof name === "string" &&
      name &&
      name !== "." &&
      name !== ".." &&
      !/[\\/\u0000-\u001f\u007f]/.test(name) &&
      typeof token === "string" &&
      token
    ) {
      return {
        url: `/dcim/download?${new URLSearchParams({ name, token })}`,
        label: `下载 ${action.toUpperCase()} 控制台（JNLP）`,
        download: true,
      };
    }
    const url = consolePageUrl(data.url ?? result.url);
    return url
      ? { url, label: `打开 ${action.toUpperCase()} 控制台`, download: false }
      : null;
  }
  if (action !== "vnc") return null;
  const raw = data.url ?? data.vnc_url ?? result.url;
  const page = consolePageUrl(raw);
  if (page) return { url: page, label: "打开 VNC 控制台", download: false };
  if (typeof raw !== "string" || !Number.isSafeInteger(hostId) || hostId <= 0)
    return null;
  let encoded: string;
  try {
    encoded = decodeURIComponent(raw);
  } catch {
    return null;
  }
  let socket = socketUrl(encoded);
  if (socket) encoded = btoa(socket);
  else {
    try {
      socket = socketUrl(atob(encoded));
    } catch {
      return null;
    }
    if (!socket) return null;
  }
  const password = data.password ?? data.pass ?? result.password ?? result.pass;
  if (typeof password !== "string") return null;
  const hostToken = data.host_token ?? result.host_token;
  const query = new URLSearchParams({
    password,
    url: encoded,
    id: String(hostId),
    type: "dcim",
  });
  if (typeof hostToken === "string") query.set("host_token", hostToken);
  return {
    url: `/dcim/novnc?${query}`,
    label: "打开 VNC 控制台",
    download: false,
  };
}
