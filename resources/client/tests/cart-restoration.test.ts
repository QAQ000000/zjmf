import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import CartPage from "../src/pages/commerce/CartPage.vue";
const state = vi.hoisted(() => ({
  cart: vi.fn(),
  quantity: vi.fn(),
  remove: vi.fn(),
  checkout: vi.fn(),
  capture: vi.fn(),
  push: vi.fn(),
  can: vi.fn(),
}));
vi.mock("vue-router", () => ({ useRouter: () => ({ push: state.push }) }));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    isAuthenticated: true,
    can: state.can,
    user: { username: "Owner" },
    bootstrap: {
      site: { terms_url: "/terms" },
      features: { registration: true },
    },
  }),
}));
vi.mock("../src/stores/checkout", () => ({
  useCheckoutStore: () => ({
    receipt: { invoiceId: 71, hostIds: [], completed: false },
    capture: state.capture,
  }),
}));
vi.mock("../src/api/commerce", () => ({
  commerce: {
    cart: state.cart,
    quantity: state.quantity,
    remove: state.remove,
    checkout: state.checkout,
  },
}));
vi.mock("../src/composables/useOverlay", () => ({
  confirmAction: vi.fn().mockResolvedValue(true),
}));
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };
const fixture = () => ({
  items: [
    {
      position: 0,
      productid: 11,
      productsname: "香港云",
      qty: 1,
      allow_qty: 1,
      billingcycle: "monthly",
      host: "host-a",
      pricing: "15",
      setup_pricing: "2",
      product_pricing: "20",
      saleproducts: "3",
      configuration: [{ label: "内存", value: "4 GB" }],
    },
  ],
  account: {
    username: "Owner",
    email: "owner@example.invalid",
    phonenumber: "13800138000",
    address: "Address",
  },
  finance: { balance: "50.00", credit_enabled: true, credit_balance: "100.00" },
  currency: { id: 1, prefix: "￥" },
  total: "17.00",
  revision: "a".repeat(64),
  raw_count: 1,
  promotion: null,
  gateways: [
    {
      name: "fixture",
      title: "测试网关",
      author_url: "data:image/png;base64,AAAA",
    },
  ],
  default_gateway: "fixture",
});
beforeEach(() => {
  vi.clearAllMocks();
  state.can.mockReturnValue(true);
  state.cart.mockResolvedValue({ data: fixture() });
  state.checkout.mockResolvedValue({ status: 200, data: { invoiceid: 71 } });
});
describe("QRccart checkout layout and explicit actions", () => {
  it("puts account/payment before the compact product summary, with image gateways, collapsed configuration and explicit quantity updates", async () => {
    const wrapper = mount(CartPage, { global });
    await flushPromises();
    expect(wrapper.findAll(".cart-main > .cart-panel")).toHaveLength(1);
    expect(wrapper.findAll(".cart-main h2").map((node) => node.text())).toEqual(
      ["支付订单"],
    );
    expect(wrapper.find(".legacy-page-actions").exists()).toBe(false);
    expect(
      wrapper
        .findAll(".cart-order > .cart-panel-body > div")
        .map((node) => node.classes()[0]),
    ).toEqual(["cart-account", "cart-notes", "cart-payment"]);
    expect(wrapper.get("#order-notes").attributes("type")).toBe("text");
    expect(wrapper.get("#order-notes").attributes("maxlength")).toBe("200");
    expect(wrapper.find(".cart-main .cart-account").text()).toContain(
      "owner@example.invalid",
    );
    expect(
      wrapper.find(".cart-main .cart-gateways img").attributes("alt"),
    ).toBe("测试网关");
    expect(wrapper.find("aside.cart-summary .cart-item").text()).toContain(
      "香港云",
    );
    expect(
      wrapper.find("details.cart-configuration").attributes("open"),
    ).toBeUndefined();
    expect(wrapper.find(".cart-line-prices").text()).toContain("客户优惠");
    await wrapper.get("#cart-terms").setValue(true);
    await wrapper.get("#cart-qty-0").setValue(3);
    expect(state.quantity).not.toHaveBeenCalled();
    const updated = fixture();
    updated.items[0]!.qty = 3;
    updated.revision = "b".repeat(64);
    state.quantity.mockResolvedValue({ data: updated });
    await wrapper.get("form.cart-quantity").trigger("submit");
    await flushPromises();
    expect(state.quantity).toHaveBeenCalledWith(0, 3);
    expect(
      (wrapper.get("#cart-terms").element as HTMLInputElement).checked,
    ).toBe(false);
    expect(wrapper.find(".cart-mobile-total").exists()).toBe(true);
    wrapper.unmount();
  });
  it("preserves a balance intent in the trusted receipt while checkout still sends only the existing explicit revision and positions", async () => {
    const wrapper = mount(CartPage, { global });
    await flushPromises();
    await wrapper
      .get("input[name=payment-intent][value=balance]")
      .setValue(true);
    await wrapper.get("#cart-terms").setValue(true);
    await wrapper.get(".cart-submit").trigger("click");
    await flushPromises();
    expect(state.checkout).toHaveBeenCalledWith({
      positions: [0],
      revision: "a".repeat(64),
      payment: "fixture",
      notes: "",
      terms: true,
    });
    expect(state.capture).toHaveBeenCalledWith(
      { invoiceid: 71 },
      200,
      "balance",
    );
    expect(state.push).toHaveBeenCalledWith("/payment/71");
    expect(wrapper.text()).toContain("订单创建后");
    wrapper.unmount();
  });
  it("does not offer finance controls to an orders-only contact", async () => {
    state.can.mockImplementation((permission) => permission === "orders");
    const cart = fixture();
    cart.account.email = "";
    cart.account.phonenumber = "";
    cart.account.address = "";
    state.cart.mockResolvedValue({ data: cart });
    const wrapper = mount(CartPage, { global });
    await flushPromises();
    expect(wrapper.find("input[name=payment-intent]").exists()).toBe(false);
    expect(wrapper.text()).not.toContain("owner@example.invalid");
    wrapper.unmount();
  });
  it("keeps partial balance available but does not offer credit below the order total", async () => {
    const cart = fixture();
    cart.finance.balance = "5.00";
    cart.finance.credit_balance = "10.00";
    state.cart.mockResolvedValue({ data: cart });
    const wrapper = mount(CartPage, { global });
    await flushPromises();
    expect(wrapper.find('input[value="balance"]').exists()).toBe(true);
    expect(wrapper.find('input[value="credit"]').exists()).toBe(false);
    expect(state.checkout).not.toHaveBeenCalled();
    wrapper.unmount();
  });
});
