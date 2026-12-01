import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import { createPinia, setActivePinia } from "pinia";
import BatchRenewPage from "../src/pages/services/BatchRenewPage.vue";
import ServiceChartsPage from "../src/pages/services/ServiceChartsPage.vue";
import ServiceDetailPage from "../src/pages/services/ServiceDetailPage.vue";
import {
  serviceDetailFixture,
  servicePanelFixture,
} from "./service-detail-fixtures";
import { chartGeometry, normalizeSeries } from "../src/modules/services/charts";

const api = vi.hoisted(() => ({
  request: vi.fn(),
  push: vi.fn(),
  permissions: ["products", "manageproducts", "orders"],
  definitions: true as boolean | "dedicated",
}));
const route = reactive({
  params: { id: "41" },
  query: { ids: "41,42" } as Record<string, unknown>,
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({
    push: api.push,
    replace: vi.fn(async (to) => {
      route.query = to.query;
    }),
  }),
}));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: api.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    bootstrap: { currency: { prefix: "￥" } },
    can: (permission: string) => api.permissions.includes(permission),
  }),
}));
const global = {
  stubs: { RouterLink: { template: "<a><slot /></a>" }, HostCategories: true },
};

beforeEach(() => {
  setActivePinia(createPinia());
  vi.clearAllMocks();
  api.push.mockImplementation(async (to) => {
    if (to?.query) route.query = to.query;
  });
  api.permissions = ["products", "manageproducts", "orders", "invoices"];
  api.definitions = true;
  route.params.id = "41";
  route.query = { ids: "41,42" };
  api.request.mockImplementation(
    async (path: string, options?: { method?: string }) => {
      if (path === "/hosts/renew/batch" && options?.method === "POST")
        return { status: 200, data: { invoice_id: 91 } };
      if (path === "/hosts/renew/batch")
        return {
          status: 200,
          data: {
            hosts: [
              {
                id: 41,
                name: "服务器",
                dedicatedip: "192.0.2.1",
                amount: "100.00",
                saleproducts: "20",
                billingcycle: "monthly",
                nextduedate: 1800000000,
                nextduedate_renew: 1802592000,
                allow_billingcycle: [
                  {
                    billingcycle: "monthly",
                    billingcycle_zh: "月付",
                    amount: "100",
                    saleproducts: "20",
                  },
                  {
                    billingcycle: "annually",
                    billingcycle_zh: "年付",
                    amount: "1000",
                    saleproducts: "200",
                  },
                ],
              },
            ],
            total: "100",
            totalsale: "20",
            currency: { prefix: "￥", suffix: "元" },
          },
        };
      if (path === "/hosts/41/presentation")
        return { status: 200, data: serviceDetailFixture("dedicated") };
      if (path === "/hosts/41/panel")
        return {
          status: 200,
          data: {
            ...servicePanelFixture(),
            power: true,
            controls: [{ type: "default", function: "on", name: "开机" }],
          },
        };
      if (path === "/hosts/41/module")
        return {
          status: 200,
          data:
            api.definitions === "dedicated"
              ? [{ function: "module_chart", name: "图表" }]
              : api.definitions
                ? [
                    {
                      function: "module_chart",
                      name: "图表",
                      select: [{ type: "cpu", title: "CPU", select: [] }],
                    },
                    { function: "status", name: "电源状态" },
                  ]
                : [],
        };
      if (path === "/hosts/41/module/traffic/ports")
        return {
          status: 200,
          data: { ports: [{ switch_id: 91, name: "eth0" }] },
        };
      if (path === "/hosts/41/module/traffic")
        return {
          status: 200,
          data: {
            unit: "Mbps",
            traffic: [
              { type: "in", time: 1800000000000, value: 12.5 },
              { type: "out", time: 1800000000000, value: 3 },
            ],
          },
        };
      if (path === "/hosts/41/module/charts")
        return {
          status: 200,
          data: {
            unit: "%",
            chart_type: "area",
            label: ["CPU"],
            list: [
              [
                { time: "2026-11-30 09:00:00", value: 17.5 },
                { time: "2026-11-30 10:00:00", value: 42 },
              ],
            ],
          },
        };
      if (path === "/hosts/41/module/status")
        return { status: 200, data: { power: "on", msg: "运行正常" } };
      if (path === "/hosts/41")
        return {
          status: 200,
          data: {
            host: {
              id: 41,
              product_name: "服务器",
              domain: "",
              dedicatedip: "",
              domainstatus: "Active",
              password: "secret",
              config_option: [],
              custom_field: [],
            },
          },
        };
      throw new Error(`Unexpected API ${path}`);
    },
  );
});

describe("batch renewal uses the quote and confirmed eligible selection", () => {
  it("shows discounted totals, omits ineligible ids and submits the actual invoice_id contract", async () => {
    const wrapper = mount(BatchRenewPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("80.00");
    expect(wrapper.text()).toContain("部分服务不符合续费条件");
    await wrapper.find("input[type=checkbox]").setValue(true);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/hosts/renew/batch",
      expect.objectContaining({
        method: "POST",
        body: { ids: [41], billingcycles: { 41: "monthly" } },
      }),
    );
    expect(api.push).toHaveBeenCalledWith("/payment/91");
    wrapper.unmount();
  });
  it("invalidates confirmation after cycle changes and encodes the existing billingcycles query syntax", async () => {
    const wrapper = mount(BatchRenewPage, { global });
    await flushPromises();
    await wrapper.find("input[type=checkbox]").setValue(true);
    await wrapper.find("select").setValue("annually");
    await flushPromises();
    expect(api.request).toHaveBeenLastCalledWith(
      "/hosts/renew/batch",
      expect.objectContaining({
        query: { ids: [41, 42], "billingcycles[41]": "annually" },
      }),
    );
    expect(
      (wrapper.find("input[type=checkbox]").element as HTMLInputElement)
        .checked,
    ).toBe(false);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(
      api.request.mock.calls.filter((call) => call[1]?.method === "POST"),
    ).toHaveLength(0);
    wrapper.unmount();
  });
  it("products-only contacts can see the quote but cannot create a renewal invoice", async () => {
    api.permissions = ["products"];
    const wrapper = mount(BatchRenewPage, { global });
    await flushPromises();
    await wrapper.find("input[type=checkbox]").setValue(true);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(wrapper.text()).toContain("发起续费需要订单权限");
    expect(
      api.request.mock.calls.filter((call) => call[1]?.method === "POST"),
    ).toHaveLength(0);
    wrapper.unmount();
  });
});

describe("module charts and power are driven by existing server capabilities", () => {
  it("reads discovered chart types, preserves actual data and renders no NaN geometry", async () => {
    const wrapper = mount(ServiceChartsPage, { global });
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/hosts/41/module/charts",
      expect.objectContaining({
        query: expect.objectContaining({ type: "cpu" }),
      }),
    );
    expect(wrapper.find("svg[role=img]").attributes("aria-label")).toContain(
      "CPU",
    );
    expect(wrapper.text()).toContain("17.5");
    expect(wrapper.html()).not.toContain("NaN");
    wrapper.unmount();
  });
  it("uses existing dedicated switch ports and traffic instead of inventing a module flow endpoint", async () => {
    api.definitions = "dedicated";
    const wrapper = mount(ServiceChartsPage, { global });
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith("/hosts/41/module/traffic/ports");
    expect(api.request).toHaveBeenCalledWith(
      "/hosts/41/module/traffic",
      expect.objectContaining({
        query: expect.objectContaining({ switch_id: 91, port_name: "eth0" }),
      }),
    );
    expect(wrapper.text()).toContain("流量 · eth0");
    expect(wrapper.text()).toContain("进流量");
    expect(wrapper.text()).toContain("出流量");
    expect(wrapper.text()).toContain("12.5");
    expect(wrapper.find("svg").exists()).toBe(true);
    expect(
      api.request.mock.calls.some((call) => call[0].endsWith("/charts")),
    ).toBe(false);
    wrapper.unmount();
  });
  it("does not invent CPU/flow requests when a module has no chart definitions", async () => {
    api.definitions = false;
    const wrapper = mount(ServiceChartsPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("没有提供可用图表");
    expect(
      api.request.mock.calls.some((call) => call[0].endsWith("/charts")),
    ).toBe(false);
    wrapper.unmount();
  });
  it("reads power only for a declared capability and translates the dedicated power payload", async () => {
    const wrapper = mount(ServiceDetailPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "控制面板")!
      .trigger("click");
    await flushPromises();
    expect(api.request).toHaveBeenCalledWith(
      "/hosts/41/module/status",
      expect.objectContaining({
        query: { type: "host" },
      }),
    );
    expect(wrapper.text()).toContain("电源状态：运行中");
    expect(wrapper.text()).toContain("运行正常");
    wrapper.unmount();
  });
  it("rejects malformed chart samples and always produces finite coordinates including an empty chart", () => {
    const lines = normalizeSeries({
      label: ["CPU", "内存"],
      list: [
        [
          { time: "09:00", value: "25.5" },
          { time: "09:01", value: "NaN" },
          { time: "09:02", value: " " },
          { time: "09:03", value: {} },
        ],
        [{ time: "09:00", value: -1 }],
      ],
    });
    expect(
      lines.map((line) => line.points.map((point) => point.value)),
    ).toEqual([[25.5], [-1]]);
    const geometry = chartGeometry(lines);
    expect(Number.isFinite(geometry.x(0, 1))).toBe(true);
    expect(Number.isFinite(geometry.y(25.5))).toBe(true);
    expect(Number.isFinite(chartGeometry([]).y(0))).toBe(true);
  });
});
