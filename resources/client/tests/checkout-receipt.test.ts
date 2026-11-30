import { beforeEach, expect, it } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { useCheckoutStore } from "@/stores/checkout";
beforeEach(() => setActivePinia(createPinia()));
it("records only a successful server receipt with bounded positive IDs", () => {
  const checkout = useCheckoutStore();
  checkout.capture(
    { invoiceid: "91", hostid: [1, "2", "", -1, "1<script>", null] },
    200,
  );
  expect(checkout.receipt).toEqual({
    invoiceId: 91,
    hostIds: [1, 2],
    completed: false,
  });
  checkout.capture({ invoiceid: 1 }, 403);
  expect(checkout.receipt).toBeNull();
});
it("clears private order metadata after logout", () => {
  const checkout = useCheckoutStore();
  checkout.capture({ hostid: [7] }, 1001);
  expect(checkout.receipt?.completed).toBe(true);
  window.dispatchEvent(new Event("client:logout"));
  expect(checkout.receipt).toBeNull();
});

it("binds payment intent only to a successful receipt and clears it on identity change", () => {
  const checkout = useCheckoutStore();
  checkout.capture({ invoiceid: 91 }, 200, "balance");
  expect(checkout.receipt).toMatchObject({ invoiceId: 91, intent: "balance" });
  window.dispatchEvent(new Event("client:identity-changed"));
  expect(checkout.receipt).toBeNull();
  checkout.capture({ invoiceid: 92, intent: "credit" }, 200);
  expect(checkout.receipt).not.toHaveProperty("intent");
  checkout.capture({ invoiceid: 93 }, 403, "credit");
  expect(checkout.receipt).toBeNull();
});
