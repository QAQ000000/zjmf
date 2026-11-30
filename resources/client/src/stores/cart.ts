import { ref } from "vue";
import { defineStore } from "pinia";
import { request } from "@/api/http";
import type { Cart } from "@/api/commerce";

export const useCartStore = defineStore("cart-summary", () => {
  const count = ref<number | null>(null);
  let epoch = 0;
  let inflight: Promise<void> | null = null;
  function clear() {
    epoch++;
    inflight = null;
    count.value = null;
  }
  function record(cart: Cart) {
    count.value = Array.isArray(cart.items)
      ? cart.items.reduce(
          (sum, item) => sum + Math.max(0, Number(item.qty) || 0),
          0,
        )
      : null;
  }
  async function load(): Promise<void> {
    if (inflight) return inflight;
    const current = epoch;
    inflight = request<Cart>("/commerce/cart")
      .then((result) => {
        if (current === epoch) record(result.data);
      })
      .catch(() => {
        if (current === epoch) count.value = null;
      })
      .finally(() => {
        if (current === epoch) inflight = null;
      });
    return inflight;
  }
  window.addEventListener("client:identity-changed", clear);
  window.addEventListener("client:cart-changed", () => {
    clear();
    void load();
  });
  window.addEventListener("client:cart-loaded", (event) =>
    record((event as CustomEvent<Cart>).detail),
  );
  return { count, record, load, clear };
});
