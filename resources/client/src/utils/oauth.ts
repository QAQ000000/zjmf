import { ref } from "vue";
const key = "zjmf.client.oauth.pending-link";
export interface PendingOauthLink {
  ticket: string;
  provider: string;
}
function restore(): PendingOauthLink | null {
  try {
    const value = JSON.parse(
      sessionStorage.getItem(key) ?? "null",
    ) as PendingOauthLink | null;
    return value &&
      typeof value.ticket === "string" &&
      typeof value.provider === "string"
      ? value
      : null;
  } catch {
    return null;
  }
}
export const pendingOauthLink = ref<PendingOauthLink | null>(restore());
export function setPendingOauthLink(value: PendingOauthLink | null) {
  pendingOauthLink.value = value;
  try {
    if (value) sessionStorage.setItem(key, JSON.stringify(value));
    else sessionStorage.removeItem(key);
  } catch {
    /* A pending association remains in memory if storage is unavailable. */
  }
}
