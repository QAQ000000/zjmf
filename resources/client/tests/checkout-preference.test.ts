import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import PaymentPage from "@/pages/commerce/PaymentPage.vue";
import { useCheckoutStore } from "@/stores/checkout";
const calls = vi.hoisted(() => ({
  invoice: vi.fn(),
  payment: vi.fn(),
  status: vi.fn(),
  balance: vi.fn(),
  credit: vi.fn(),
  confirm: vi.fn(),
}));
vi.mock("@/api/commerce", () => ({ commerce: calls }));
vi.mock("@/composables/useOverlay", () => ({ confirmAction: calls.confirm }));
vi.mock("vue-router", () => ({
  useRoute: () => ({ params: { invoiceId: "71" } }),
}));
beforeEach(() => {
  setActivePinia(createPinia());
  vi.clearAllMocks();
  calls.invoice.mockResolvedValue({
    data: {
      detail: { id: 71, status: "Unpaid", total: "10.00", payment: "fixture" },
      invoice_items: [],
      gateway_list: [{ name: "fixture", title: "在线支付" }],
      currency: { prefix: "¥", suffix: "" },
      credit: "20.00",
    },
  });
  calls.payment.mockResolvedValue({
    data: {
      credit: "20.00",
      client: { is_open_credit_limit: true, credit_limit_balance: "100.00" },
    },
  });
  calls.status.mockResolvedValue({
    data: { state: "pending", host_ids: [], invoice_id: 71 },
  });
  calls.confirm.mockResolvedValue(true);
});
it("shows the checkout payment preference without charging until a new explicit confirmation", async () => {
  useCheckoutStore().capture({ invoiceid: 71 }, 200, "balance");
  const wrapper = mount(PaymentPage, {
    global: { stubs: { RouterLink: { template: "<a><slot /></a>" } } },
  });
  await flushPromises();
  expect(wrapper.get("[data-checkout-preference]").text()).toContain(
    "账户余额",
  );
  expect(calls.balance).not.toHaveBeenCalled();
  expect(calls.credit).not.toHaveBeenCalled();
  await wrapper
    .findAll("button")
    .find((item) => item.text() === "使用余额")!
    .trigger("click");
  await flushPromises();
  expect(calls.confirm).toHaveBeenCalledOnce();
  expect(calls.balance).toHaveBeenCalledWith(71);
  wrapper.unmount();
});
it("does not apply a payment choice from another invoice", async () => {
  useCheckoutStore().capture({ invoiceid: 72 }, 200, "credit");
  const wrapper = mount(PaymentPage, {
    global: { stubs: { RouterLink: true } },
  });
  await flushPromises();
  expect(wrapper.find("[data-checkout-preference]").exists()).toBe(false);
  expect(calls.balance).not.toHaveBeenCalled();
  expect(calls.credit).not.toHaveBeenCalled();
  wrapper.unmount();
});
