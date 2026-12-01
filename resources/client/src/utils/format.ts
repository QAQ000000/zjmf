export const money = (amount: unknown): string => {
  const value = Number(amount);
  return Number.isFinite(value)
    ? value.toLocaleString("zh-CN", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      })
    : String(amount ?? "0.00");
};
export const date = (value: unknown): string => {
  if (!value) return "—";
  const numeric = Number(value);
  const parsed = new Date(
    Number.isFinite(numeric) ? numeric * 1000 : String(value),
  );
  return Number.isNaN(parsed.getTime())
    ? String(value)
    : parsed.toLocaleString("zh-CN", { hour12: false });
};
export function safeUrl(value: unknown): string {
  if (typeof value !== "string" || /[\\\u0000-\u0020]/.test(value)) return "";
  if (value.startsWith("/") && !value.startsWith("//")) return value;
  try {
    const url = new URL(value);
    return ["http:", "https:"].includes(url.protocol) ? url.href : "";
  } catch {
    return "";
  }
}
export function safeReturn(value: unknown): string {
  if (typeof value !== "string" || !value.startsWith("/client/"))
    return "/dashboard";
  let decoded: string;
  try {
    decoded = decodeURIComponent(value);
  } catch {
    return "/dashboard";
  }
  if (
    /[\\\u0000-\u0020]/.test(decoded) ||
    decoded.includes("/../") ||
    decoded.includes("/./")
  )
    return "/dashboard";
  const target = value.slice("/client".length);
  return target.startsWith("//") || decoded.startsWith("/client//")
    ? "/dashboard"
    : target;
}

/**
 * Server-provided enum labels. Falls back to the raw value so a newly added
 * enum shows something instead of an empty cell while the API catches up.
 */
export function enumLabel(
  labels: Record<string, string> | undefined,
  value: unknown,
): string {
  const key = String(value ?? "");
  return labels?.[key] ?? key ?? "";
}
