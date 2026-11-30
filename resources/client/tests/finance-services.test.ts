import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import { createPinia, setActivePinia } from "pinia";
import AddFundsPage from "../src/pages/finance/AddFundsPage.vue";
import TaxInvoicePage from "../src/pages/finance/TaxInvoicePage.vue";
import RenewPage from "../src/pages/services/RenewPage.vue";
import ContractsPage from "../src/pages/finance/ContractsPage.vue";

const api = vi.hoisted(() => ({
  request: vi.fn(),
  push: vi.fn(),
  freeVoucher: false,
}));
const route = reactive({ params: { id: "41" }, query: {} });
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({ push: api.push }),
}));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: api.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    bootstrap: { currency: { prefix: "￥" } },
    can: () => true,
  }),
}));
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };

beforeEach(() => {
  setActivePinia(createPinia());
  vi.clearAllMocks();
  api.freeVoucher = false;
  api.request.mockImplementation(
    async (path: string, options?: { method?: string }) => {
      if (path === "/funds" && options?.method === "POST")
        return { status: 200, data: { invoice_id: 91 } };
      if (path === "/funds")
        return {
          status: 200,
          data: {
            allow_recharge: 1,
            credit: "20.00",
            addfunds_minimum: "10",
            addfunds_maximum: "500",
            addfunds_maximum_balance: "1000",
            gateways: [{ name: "test", title: "测试支付" }],
            currency: { prefix: "￥" },
          },
        };
      if (path === "/vouchers/request")
        return {
          status: 200,
          data: {
            invoices: [
              { id: 11, subtotal: "25.00" },
              { id: 12, subtotal: "30.00" },
            ],
            total: 40,
          },
        };
      if (path === "/vouchers/issue" && options?.method === "POST")
        return api.freeVoucher
          ? { status: 1001, msg: "开票成功" }
          : { status: 200, data: { invoice_id: 92 } };
      if (path === "/vouchers/issue")
        return {
          status: 200,
          data: {
            title: { person: [{ id: 21, title: "个人" }] },
            post: [{ id: 31, province: "北京" }],
            express: [{ id: 41, name: "快递", price: "5.00" }],
            voucher_amount: "0.00",
          },
        };
      if (path === "/vouchers")
        return { status: 200, data: { voucher: [], total: 0 } };
      if (path === "/hosts/41/renew" && options?.method === "POST")
        return { status: 200, data: { invoiceid: 93 } };
      if (path === "/hosts/41/renew")
        return {
          status: 200,
          data: {
            host: { amount: "100", billingcycle: "monthly" },
            cycle: [
              {
                billingcycle: "monthly",
                billingcycle_zh: "月付",
                amount: "100.00",
                saleproducts: "20.00",
              },
            ],
          },
        };
      if (path === "/contracts/hosts")
        return {
          status: 200,
          data: {
            hosts: [{ id: 41, name: "产品", domain: "service.test" }],
            count: 1,
          },
        };
      if (path === "/contracts" && options?.method === "POST")
        return {
          status: 200,
          data: {
            id: 94,
            contract: { name: "产品合同", content_html: "<p>条款</p>" },
            host: { name: "产品" },
          },
        };
      if (path === "/contracts")
        return { status: 200, data: { lists: [], total: 0, bases: [] } };
      throw new Error(`Unexpected API ${path}`);
    },
  );
});

async function selectVoucher(wrapper: ReturnType<typeof mount>) {
  await wrapper
    .findAll("button")
    .find((button) => button.text() === "申请开票")!
    .trigger("click");
  await flushPromises();
  const checkboxes = wrapper.findAll("input[type=checkbox]");
  await checkboxes[0]!.setValue(true);
  await checkboxes[1]!.setValue(true);
  await wrapper
    .findAll("button")
    .find((button) => button.text().startsWith("确认选中账单"))!
    .trigger("click");
  await flushPromises();
  const select = wrapper.findAll("select");
  await select[0]!.setValue("21");
  await select[1]!.setValue("31");
  await select[2]!.setValue("41");
}

describe("funding and voucher payment contracts", () => {
  it("routes recharge to data.invoice_id, without treating it as a normal id", async () => {
    const wrapper = mount(AddFundsPage, { global });
    await flushPromises();
    await wrapper.find("input[type=number]").setValue("50.00");
    await wrapper.find("select").setValue("test");
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/funds",
      expect.objectContaining({
        method: "POST",
        body: { amount: 50, payment: "test" },
      }),
    );
    expect(api.push).toHaveBeenCalledWith("/payment/91");
    wrapper.unmount();
  });
  it("uses the dedicated voucher fee invoice_id only after confirmed selection", async () => {
    const wrapper = mount(TaxInvoicePage, { global });
    await flushPromises();
    await selectVoucher(wrapper);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/vouchers/issue",
      expect.objectContaining({
        method: "POST",
        body: {
          invoice_ids: [11, 12],
          type_id: 21,
          post_id: 31,
          express_id: 41,
        },
      }),
    );
    expect(api.push).toHaveBeenCalledWith("/payment/92");
    wrapper.unmount();
  });
  it("accepts a zero-fee status1001 voucher result without a data object and opens no payment page", async () => {
    api.freeVoucher = true;
    const wrapper = mount(TaxInvoicePage, { global });
    await flushPromises();
    await selectVoucher(wrapper);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(wrapper.text()).toContain("开票申请已提交");
    expect(api.push).not.toHaveBeenCalled();
    wrapper.unmount();
  });
  it("clears selected invoices and blocks issue preparation when the list page changes", async () => {
    const wrapper = mount(TaxInvoicePage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "申请开票")!
      .trigger("click");
    await flushPromises();
    await wrapper.findAll("input[type=checkbox]")[0]!.setValue(true);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "下一页")!
      .trigger("click");
    await flushPromises();
    const prepare = wrapper
      .findAll("button")
      .find((button) => button.text().startsWith("确认选中账单"))!;
    expect(prepare.attributes("disabled")).toBeDefined();
    expect(
      api.request.mock.calls.filter((call) => call[0] === "/vouchers/issue"),
    ).toHaveLength(0);
    wrapper.unmount();
  });
});

describe("host renew and contract application", () => {
  it("shows the real discounted cycle amount and follows invoiceid after renewal", async () => {
    const wrapper = mount(RenewPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("80.00");
    expect(wrapper.text()).not.toContain("100.00");
    await wrapper.find("input[type=radio]").setValue(true);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.push).toHaveBeenCalledWith("/payment/93");
    wrapper.unmount();
  });
  it("reads the actual eligible hosts envelope and submits both legacy create keys explicitly", async () => {
    const wrapper = mount(ContractsPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "申请产品合同")!
      .trigger("click");
    await flushPromises();
    expect(wrapper.text()).toContain("service.test");
    await wrapper.find("select").setValue("41");
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/contracts",
      expect.objectContaining({ method: "POST", body: { tplid: 0, hid: 41 } }),
    );
    expect(api.push).toHaveBeenCalledWith("/contracts/94");
    wrapper.unmount();
  });
});
