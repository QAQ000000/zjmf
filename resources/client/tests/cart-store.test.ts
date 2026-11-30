import { beforeEach, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { useCartStore } from "@/stores/cart";
import { setBearer } from "@/api/http";
beforeEach(() => {
  setActivePinia(createPinia());
  setBearer("");
});
it("keeps one shared cart count and updates it after a confirmed mutation", async () => {
  const fetcher = vi.fn().mockResolvedValueOnce(
    new Response(
      JSON.stringify({
        status: 200,
        data: { items: [{ qty: 2 }, { qty: 3 }] },
      }),
    ),
  );
  vi.stubGlobal("fetch", fetcher);
  const cart = useCartStore();
  await Promise.all([cart.load(), cart.load()]);
  expect(fetcher).toHaveBeenCalledOnce();
  expect(cart.count).toBe(5);
  window.dispatchEvent(
    new CustomEvent("client:cart-loaded", { detail: { items: [{ qty: 1 }] } }),
  );
  expect(cart.count).toBe(1);
  window.dispatchEvent(new Event("client:identity-changed"));
  expect(cart.count).toBeNull();
  vi.unstubAllGlobals();
});
it("cannot restore the previous account cart summary after the identity changes", async () => {
  let finish!: (value: Response) => void;
  vi.stubGlobal(
    "fetch",
    vi.fn(
      () =>
        new Promise<Response>((resolve) => {
          finish = resolve;
        }),
    ),
  );
  const cart = useCartStore(),
    loading = cart.load();
  window.dispatchEvent(new Event("client:identity-changed"));
  finish(
    new Response(
      JSON.stringify({ status: 200, data: { items: [{ qty: 99 }] } }),
    ),
  );
  await loading;
  expect(cart.count).toBeNull();
  vi.unstubAllGlobals();
});
