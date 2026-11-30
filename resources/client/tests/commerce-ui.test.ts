import { confirmAction } from "../src/composables/useOverlay";
import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import { ApiError } from "../src/api/http";
import ServiceOperationPage from "../src/pages/services/ServiceOperationPage.vue";
import PaymentPage from "../src/pages/commerce/PaymentPage.vue";
import CartPage from "../src/pages/commerce/CartPage.vue";
import { createPinia, setActivePinia } from "pinia";

const state = vi.hoisted(() => ({
  authenticated: false,
  can: vi.fn(),
  request: vi.fn(),
  invoice: vi.fn(),
  payment: vi.fn(),
  status: vi.fn(),
  cart: vi.fn(),
  checkout: vi.fn(),
  push: vi.fn(),
  balance: vi.fn(),
  credit: vi.fn(),
  removeBalance: vi.fn(),
}));
const route = reactive({
  params: { id: "41", operation: "password", invoiceId: "71" },
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({ push: state.push }),
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    isAuthenticated: state.authenticated,
    can: state.can,
    token: "test-only",
  }),
}));
vi.mock("../src/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("../src/api/http")>();
  return { ...actual, request: state.request };
});
vi.mock("../src/api/commerce", () => ({
  commerce: {
    invoice: state.invoice,
    payment: state.payment,
    status: state.status,
    cart: state.cart,
    checkout: state.checkout,
    balance: state.balance,
    credit: state.credit,
    removeBalance: state.removeBalance,
  },
}));
const global = {
  stubs: { teleport: true, RouterLink: { template: "<a><slot /></a>" } },
};

beforeEach(() => {
  setActivePinia(createPinia());
  vi.clearAllMocks();
  state.authenticated = false;
  route.params.invoiceId = "71";
  state.can.mockReturnValue(true);
  state.cart.mockResolvedValue({
    data: {
      items: [{ position: 0, productid: 11, productsname: "测试商品", qty: 1 }],
      currency: { id: 1 },
      total: "10.00",
      revision: "a".repeat(64),
      gateways: [],
      default_gateway: "",
      raw_count: 1,
      promotion: null,
    },
  });
  state.invoice.mockResolvedValue({
    data: {
      detail: { id: 71, status: "Unpaid", total: "10.00", payment: "fixture" },
      invoice_items: [],
      gateway_list: [{ name: "fixture", title: "测试支付" }],
      currency: { id: 1, prefix: "￥", suffix: "" },
      credit: "0.00",
    },
  });
  state.payment.mockResolvedValue({
    data: { payment: "fixture", total: "10.00", credit: "0" },
  });
  state.status.mockResolvedValue({
    data: { state: "pending", host_ids: [], invoice_id: 71 },
  });
});

describe("service management permissions and step-up verification", () => {
  it("does not expose mutation forms or send operations to a viewing-only contact", async () => {
    state.can.mockReturnValue(false);
    const wrapper = mount(ServiceOperationPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("没有产品管理权限");
    expect(wrapper.find("form").exists()).toBe(false);
    expect(state.request).not.toHaveBeenCalled();
    wrapper.unmount();
  });
  it("recognizes the actual nested secondary-verification response without auto-retrying the destructive action", async () => {
    state.request.mockRejectedValue(
      new ApiError(400, {
        msg: "This operation requires secondary verification",
        data: { second_verify: [{ name: "email" }] },
      }),
    );
    vi.mocked(confirmAction).mockResolvedValue(true);
    const wrapper = mount(ServiceOperationPage, { global });
    await wrapper
      .findAll("input[type=password]")[0]!
      .setValue("new-test-password");
    await wrapper
      .findAll("input[type=password]")[1]!
      .setValue("new-test-password");
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledTimes(1);
    expect(state.request.mock.calls[0]?.[0]).toBe(
      "/hosts/41/module/repassword",
    );
    expect(wrapper.find("[role=dialog]").exists()).toBe(true);
    wrapper.unmount();
  });
});

describe("gateway payment isolation", () => {
  it("does not pay a different invoice when the route changes while theme confirmation is still open", async () => {
    state.invoice.mockResolvedValue({
      data: {
        detail: {
          id: 71,
          status: "Unpaid",
          total: "10.00",
          payment: "fixture",
        },
        invoice_items: [],
        gateway_list: [],
        currency: { id: 1 },
        credit: "20.00",
      },
    });
    let decide!: (value: boolean) => void;
    vi.mocked(confirmAction).mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          decide = resolve;
        }),
    );
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "使用余额")!
      .trigger("click");
    await flushPromises();
    expect(state.balance).not.toHaveBeenCalled();
    route.params.invoiceId = "72";
    await flushPromises();
    decide(true);
    await flushPromises();
    expect(state.balance).not.toHaveBeenCalled();
    expect(state.credit).not.toHaveBeenCalled();
    wrapper.unmount();
  });
  it("renders HTML-only gateway documents inside an opaque sandbox, never in the application DOM", async () => {
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    state.payment.mockResolvedValue({
      data: {
        intent: {
          type: "document",
          document:
            '<script>parent.localStorage.clear()</script><form action="https://pay.invalid"></form>',
        },
      },
    });
    await wrapper.find(".payment-start").trigger("click");
    await flushPromises();
    const frame = wrapper.find("iframe");
    expect(frame.exists()).toBe(true);
    expect(frame.attributes("sandbox")).toContain("allow-forms");
    expect(frame.attributes("sandbox")).not.toContain("allow-same-origin");
    expect(frame.attributes("referrerpolicy")).toBe("no-referrer");
    expect(wrapper.find("script").exists()).toBe(false);
    expect(wrapper.find('form[action="https://pay.invalid"]').exists()).toBe(
      false,
    );
    wrapper.unmount();
  });
  it("ignores a gateway result belonging to an invoice left during payment preparation", async () => {
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    let finish!: (result: unknown) => void;
    state.payment.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          finish = resolve;
        }),
    );
    await wrapper.find(".payment-start").trigger("click");
    await flushPromises();
    route.params.invoiceId = "72";
    await flushPromises();
    expect(state.invoice).toHaveBeenLastCalledWith(72);
    const pollsBefore = state.status.mock.calls.length;
    finish({
      data: {
        intent: { type: "document", document: "<form>Old invoice</form>" },
      },
    });
    await flushPromises();
    expect(wrapper.find("iframe").exists()).toBe(false);
    expect(wrapper.text()).not.toContain("Old invoice");
    expect(state.status).toHaveBeenCalledTimes(pollsBefore);
    expect(
      wrapper.find(".payment-start").attributes("disabled"),
    ).toBeUndefined();
    wrapper.unmount();
  });
  it("does not reload a new invoice when an older invoice balance payment finishes", async () => {
    state.invoice.mockResolvedValue({
      data: {
        detail: {
          id: 71,
          status: "Unpaid",
          total: "10.00",
          payment: "fixture",
        },
        invoice_items: [],
        gateway_list: [{ name: "fixture", title: "测试支付" }],
        currency: { id: 1 },
        credit: "20.00",
      },
    });
    state.payment.mockResolvedValue({
      data: { payment: "fixture", total: "10.00", credit: "20" },
    });
    vi.mocked(confirmAction).mockResolvedValue(true);
    let finish!: (result: unknown) => void;
    state.balance.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          finish = resolve;
        }),
    );
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "使用余额")!
      .trigger("click");
    await flushPromises();
    expect(state.balance).toHaveBeenCalledWith(71);
    route.params.invoiceId = "72";
    await flushPromises();
    expect(state.invoice).toHaveBeenCalledTimes(2);
    finish({ status: 200 });
    await flushPromises();
    expect(state.invoice).toHaveBeenCalledTimes(2);
    wrapper.unmount();
  });
  it("offers enabled credit payment from the invoice summary even when there are no online gateways", async () => {
    state.invoice.mockResolvedValue({
      data: {
        detail: { id: 71, status: "Unpaid", total: "10.00", payment: "" },
        invoice_items: [],
        gateway_list: [],
        credit: "0.00",
        currency: { id: 1, prefix: "￥" },
        client: { is_open_credit_limit: 1, credit_limit_balance: "65.00" },
      },
    });
    state.credit.mockResolvedValue({ status: 200, data: { invoiceid: 71 } });
    vi.mocked(confirmAction).mockResolvedValue(true);
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    const button = wrapper
      .findAll("button")
      .find((item) => item.text() === "信用额支付")!;
    expect(button.exists()).toBe(true);
    expect(wrapper.text()).toContain("65.00");
    expect(state.payment).not.toHaveBeenCalled();
    await button.trigger("click");
    await flushPromises();
    expect(state.credit).toHaveBeenCalledWith(71);
    wrapper.unmount();
  });
  it("does not offer credit payment when the invoice says the system or customer credit feature is disabled", async () => {
    state.invoice.mockResolvedValue({
      data: {
        detail: { id: 71, status: "Unpaid", total: "10.00", payment: "" },
        invoice_items: [],
        gateway_list: [],
        credit: "0.00",
        currency: { id: 1 },
        client: { is_open_credit_limit: 0, credit_limit_balance: "0.00" },
      },
    });
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    expect(
      wrapper.findAll("button").some((item) => item.text() === "信用额支付"),
    ).toBe(false);
    expect(state.payment).not.toHaveBeenCalled();
    expect(state.credit).not.toHaveBeenCalled();
    wrapper.unmount();
  });
  it("does not turn a pending payment status into a failed final state or invoke the gateway automatically", async () => {
    const wrapper = mount(PaymentPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("等待支付确认");
    expect(state.payment).toHaveBeenCalledTimes(1);
    expect(state.payment).toHaveBeenCalledWith(71, "fixture", true);
    wrapper.unmount();
  });
});

it("returns a guest from login to the same SPA cart without placing an order", async () => {
  const wrapper = mount(CartPage, { global });
  await flushPromises();
  await wrapper.find("input[type=checkbox]").setValue(true);
  await wrapper.find(".cart-submit").trigger("click");
  await flushPromises();
  expect(state.push).toHaveBeenCalledWith({
    path: "/login",
    query: { redirect: "/client/cart" },
  });
  expect(state.checkout).not.toHaveBeenCalled();
  wrapper.unmount();
});

it("shows a receipt to an orders-only contact without sending it to a forbidden invoice page", async () => {
  state.authenticated = true;
  state.can.mockImplementation((permission) => permission === "orders");
  state.checkout.mockResolvedValue({ status: 200, data: { invoiceid: 91 } });
  const wrapper = mount(CartPage, {
    global: { ...global, plugins: [createPinia()] },
  });
  await flushPromises();
  await wrapper.find("input[type=checkbox]").setValue(true);
  await wrapper.find(".cart-submit").trigger("click");
  await flushPromises();
  expect(state.checkout).toHaveBeenCalledOnce();
  expect(state.push).toHaveBeenCalledWith("/checkout/complete");
  wrapper.unmount();
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
