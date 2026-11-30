import { ref } from "vue";
import { defineStore } from "pinia";

export type CheckoutIntent = "online" | "balance" | "credit";
interface Receipt {
  invoiceId: number | null;
  hostIds: number[];
  completed: boolean;
  intent?: CheckoutIntent;
}
function positiveId(value: unknown): number | null {
  return typeof value === "number" && Number.isSafeInteger(value) && value > 0
    ? value
    : typeof value === "string" &&
        /^[1-9]\d*$/.test(value) &&
        Number.isSafeInteger(Number(value))
      ? Number(value)
      : null;
}
export const useCheckoutStore = defineStore("checkout", () => {
  // A receipt is captured only from a successful checkout response, never from URL parameters.
  const receipt = ref<Receipt | null>(null);
  function capture(data: unknown, status: number, intent?: CheckoutIntent) {
    if (![200, 1001].includes(status) || !data || typeof data !== "object") {
      receipt.value = null;
      return;
    }
    const result = data as Record<string, unknown>;
    const invoiceId = positiveId(result.invoiceid ?? result.invoice_id);
    const hostIds = Array.isArray(result.hostid)
      ? result.hostid.map(positiveId).filter((id): id is number => id !== null)
      : [];
    receipt.value = {
      invoiceId,
      hostIds,
      completed: status === 1001,
      ...(["online", "balance", "credit"].includes(intent ?? "")
        ? { intent }
        : {}),
    };
  }
  function clear() {
    receipt.value = null;
  }
  window.addEventListener("client:unauthenticated", clear);
  window.addEventListener("client:logout", clear);
  window.addEventListener("client:identity-changed", clear);
  return { receipt, capture, clear };
});
