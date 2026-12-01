import { confirmAction } from "../src/composables/useOverlay";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { reactive } from "vue";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import RenewPage from "@/pages/services/RenewPage.vue";
import BatchRenewPage from "@/pages/services/BatchRenewPage.vue";
import UpgradePage from "@/pages/services/UpgradePage.vue";
import ServiceListPage from "@/pages/services/ServiceListPage.vue";
import ServiceOperationPage from "@/pages/services/ServiceOperationPage.vue";
import { useCheckoutStore } from "@/stores/checkout";
const state = vi.hoisted(() => ({
  request: vi.fn(),
  push: vi.fn(),
  permissions: ["orders", "products"],
  result: { status: 200, data: { invoiceid: 93 } } as {
    status: number;
    data?: Record<string, unknown>;
    msg?: string;
  },
}));
const route = reactive({
  params: { id: "41", operation: "reinstall" },
  query: {
    ids: "41",
    domainstatus: undefined as string | undefined,
    mode: undefined as string | undefined,
  },
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({ push: state.push }),
}));
vi.mock("@/stores/auth", () => ({
  useAuthStore: () => ({
    bootstrap: { currency: { id: 1, prefix: "￥" } },
    can: (permission: string) => state.permissions.includes(permission),
  }),
}));
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: state.request,
}));
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };
let wrapper: ReturnType<typeof mount> | undefined;
beforeEach(() => {
  setActivePinia(createPinia());
  vi.clearAllMocks();
  route.params.id = "41";
  route.params.operation = "reinstall";
  route.query.domainstatus = undefined;
  route.query.mode = undefined;
  state.permissions = ["orders", "products"];
  state.result = { status: 200, data: { invoiceid: 93 } };
  vi.mocked(confirmAction).mockResolvedValue(true);
  state.request.mockImplementation(
    async (path: string, options?: { method?: string }) => {
      if (
        path.endsWith("/checkout") ||
        (options?.method === "POST" && !path.endsWith("upgradeconfig"))
      )
        return state.result;
      if (path.endsWith("upgradeconfig"))
        return options?.method === "POST"
          ? { status: 200, data: { amount_total: "10.00" } }
          : {
              status: 200,
              data: {
                host: [
                  {
                    id: 3,
                    option_type: 1,
                    option_name: "CPU",
                    subid: 11,
                    sub: [{ id: 11, option_name: "2 Core" }],
                  },
                ],
                currency: { id: 1 },
              },
            };
      if (path === "/hosts/renew/batch")
        return {
          status: 200,
          data: {
            hosts: [
              {
                id: 41,
                name: "Server",
                amount: "10",
                saleproducts: "0",
                billingcycle: "monthly",
                nextduedate: 1,
                nextduedate_renew: 2,
                allow_billingcycle: [
                  {
                    billingcycle: "monthly",
                    billingcycle_zh: "月付",
                    amount: "10",
                    saleproducts: "0",
                  },
                ],
              },
            ],
            total: "10",
            totalsale: "0",
            currency: { prefix: "￥", suffix: "" },
          },
        };
      if (path === "/hosts/41/renew")
        return {
          status: 200,
          data: {
            host: { domain: "server" },
            cycle: [
              {
                billingcycle: "monthly",
                billingcycle_zh: "月付",
                amount: "10",
              },
            ],
          },
        };
      if (path === "/hosts")
        return { status: 200, data: { host: [], total: 0, domainstatus: {} } };
      throw new Error(`Unexpected request ${path}`);
    },
  );
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.restoreAllMocks();
});
async function submit(kind: "renew" | "batch" | "upgrade") {
  wrapper = mount(
    { renew: RenewPage, batch: BatchRenewPage, upgrade: UpgradePage }[kind],
    { global },
  );
  await flushPromises();
  if (kind === "renew") await wrapper.get('input[type="radio"]').setValue(true);
  if (kind === "batch")
    await wrapper.get('input[type="checkbox"]').setValue(true);
  await wrapper.get("form").trigger("submit");
  await flushPromises();
  if (kind === "upgrade") {
    await wrapper
      .findAll("button")
      .find((item) => item.text().includes("确认升降级"))!
      .trigger("click");
    await flushPromises();
  }
}
describe("Product-only upgrade entry", () => {
  it("loads product upgrade choices directly when the detail link selects mode=product", async () => {
    route.query.mode = "product";
    const original = state.request.getMockImplementation()!;
    state.request.mockImplementation(
      (path: string, options?: { method?: string }) =>
        path === "/hosts/41/actions/upgrade" && !options?.method
          ? Promise.resolve({
              status: 200,
              data: {
                host: [
                  {
                    pid: 22,
                    host: "可升级商品方案",
                    cycle: [
                      {
                        billingcycle: "monthly",
                        price: "40.00",
                        setup_fee: "0.00",
                      },
                    ],
                  },
                ],
                old_host: { host: "当前商品", domain: "owned.example.test" },
                currency: { id: 1, prefix: "￥", suffix: "元" },
              },
            })
          : original(path, options),
    );
    wrapper = mount(UpgradePage, { global });
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/actions/upgrade",
      expect.objectContaining({ query: { currencyid: 1 } }),
    );
    expect(
      state.request.mock.calls.some(([path]) => path.endsWith("upgradeconfig")),
    ).toBe(false);
    expect(wrapper.text()).toContain("可升级商品方案");
    expect(
      wrapper.get<HTMLInputElement>('input[type="radio"]').element.value,
    ).toBe("22");
  });
});
describe("Renewal and upgrade checkout permission boundary", () => {
  for (const kind of ["renew", "batch", "upgrade"] as const) {
    for (const invoices of [false, true])
      it(`${kind}: preserves a real receipt and selects ${invoices ? "payment" : "order result"} for the current permissions`, async () => {
        if (invoices) state.permissions.push("invoices");
        await submit(kind);
        expect(useCheckoutStore().receipt).toMatchObject({
          invoiceId: 93,
          completed: false,
        });
        expect(state.push).toHaveBeenCalledWith(
          invoices ? "/payment/93" : "/checkout/complete",
        );
      });
    it(`${kind}: keeps a completed status1001 response without an invoice in the existing service flow`, async () => {
      state.result = { status: 1001, msg: "已完成", data: {} };
      await submit(kind);
      expect(state.push).not.toHaveBeenCalledWith("/checkout/complete");
      expect(
        state.push.mock.calls.some((call) =>
          String(call[0]).includes("/payment/"),
        ),
      ).toBe(false);
      if (kind === "renew")
        expect(state.push).toHaveBeenCalledWith("/services/41");
      if (kind === "batch")
        expect(state.push).toHaveBeenCalledWith("/services");
      if (kind === "upgrade") expect(wrapper!.text()).toContain("已完成");
    });
  }
});
describe("Dashboard filters and service request identity", () => {
  it("uses dashboard status on initial load and when only the route query changes", async () => {
    route.query.domainstatus = "Pending";
    wrapper = mount(ServiceListPage, { global });
    await flushPromises();
    expect(state.request).toHaveBeenLastCalledWith(
      "/hosts",
      expect.objectContaining({
        query: expect.objectContaining({ domainstatus: ["Pending"] }),
      }),
    );
    route.query.domainstatus = "Active";
    await flushPromises();
    expect(state.request).toHaveBeenLastCalledWith(
      "/hosts",
      expect.objectContaining({
        query: expect.objectContaining({ domainstatus: ["Active"] }),
      }),
    );
  });
  it("ignores an older host OS response and resets the sensitive form when the route host changes", async () => {
    state.permissions.push("manageproducts");
    let finishA!: (value: unknown) => void;
    state.request.mockImplementation((path: string) =>
      path === "/hosts/41/reinstall/options"
        ? new Promise((resolve) => {
            finishA = resolve;
          })
        : Promise.resolve({
            status: 200,
            data: {
              os: [{ os_id: 52, name: "B-system", group_name: "B" }],
              dedicated: false,
            },
          }),
    );
    wrapper = mount(ServiceOperationPage, { global });
    await flushPromises();
    const firstSignal = state.request.mock.calls[0]![1].signal as AbortSignal;
    route.params.id = "42";
    await flushPromises();
    expect(firstSignal.aborted).toBe(true);
    expect(wrapper.text()).toContain("B-system");
    finishA({
      status: 200,
      data: {
        os: [{ os_id: 11, name: "A-system", group_name: "A" }],
        dedicated: true,
      },
    });
    await flushPromises();
    expect(wrapper.text()).not.toContain("A-system");
    expect(wrapper.find("select").element.value).toBe("52");
    await wrapper
      .findAll('input[type="password"]')[0]!
      .setValue("private-A-password");
    await wrapper
      .findAll('input[type="password"]')[1]!
      .setValue("private-A-password");
    route.params.id = "43";
    await flushPromises();
    expect(
      (
        wrapper.findAll('input[type="password"]')[0]!
          .element as HTMLInputElement
      ).value,
    ).toBe("");
  });
  it("ignores a stale log request failure after a new host has loaded successfully", async () => {
    route.params.operation = "logs";
    let failA!: (error: Error) => void;
    state.request.mockImplementation((path: string) =>
      path === "/hosts/41/logs"
        ? new Promise((_, reject) => {
            failA = reject;
          })
        : Promise.resolve({
            status: 200,
            data: {
              list: [
                {
                  id: 9,
                  create_time: 1,
                  description: "B log",
                  ipaddr: "127.0.0.1",
                },
              ],
              count: 1,
            },
          }),
    );
    wrapper = mount(ServiceOperationPage, { global });
    await flushPromises();
    route.params.id = "42";
    await flushPromises();
    failA(new Error("A failed"));
    await flushPromises();
    expect(wrapper.text()).toContain("B log");
    expect(wrapper.text()).not.toContain("A failed");
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
