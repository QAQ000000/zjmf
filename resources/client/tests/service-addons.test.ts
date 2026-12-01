import { confirmAction } from "../src/composables/useOverlay";
import { mount, flushPromises } from "@vue/test-utils";
import { reactive } from "vue";
import { beforeEach, describe, expect, it, vi } from "vitest";
import AddOnsPage from "../src/pages/services/AddOnsPage.vue";
import ServiceDetailPage from "../src/pages/services/ServiceDetailPage.vue";
import {
  serviceDetailFixture,
  servicePanelFixture,
} from "./service-detail-fixtures";
const state = vi.hoisted(() => ({
  request: vi.fn(),
  push: vi.fn(),
  capture: vi.fn(),
  permissions: ["products", "orders", "invoices"],
}));
const route = reactive({
  params: { id: "41" },
  query: {} as Record<string, unknown>,
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({
    push: state.push,
    replace: vi.fn(async (to) => {
      route.query = to.query;
    }),
  }),
}));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: state.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    can: (permission: string) => state.permissions.includes(permission),
    bootstrap: { currency: { prefix: "￥" } },
  }),
}));
vi.mock("../src/stores/checkout", () => ({
  useCheckoutStore: () => ({ capture: state.capture }),
}));
const global = {
  stubs: { RouterLink: { template: "<a><slot/></a>" }, HostCategories: true },
};
beforeEach(() => {
  vi.clearAllMocks();
  state.push.mockImplementation(async (to) => {
    if (to?.query) route.query = to.query;
  });
  route.params.id = "41";
  route.query = {};
  state.permissions = ["products", "orders", "invoices"];
  vi.mocked(confirmAction).mockResolvedValue(true);
  state.request.mockImplementation(
    async (path: string, options?: { method?: string }) => {
      if (path === "/hosts/41/addons")
        return {
          status: 200,
          data: {
            host_id: 41,
            currency: { prefix: "￥", suffix: "元" },
            packets: [
              {
                id: 51,
                name: "10GB流量包",
                capacity: 10,
                price: "19.25",
                available: true,
              },
              {
                id: 52,
                name: "已售罄",
                capacity: 20,
                price: "29.25",
                available: false,
              },
            ],
            usage: {
              limit: 100,
              used: 35.5,
              packets: [
                {
                  name: "本期流量包",
                  capacity: 5,
                  price: "8.25",
                  pay_time: 1800000000,
                  used: 1,
                  leave: 4,
                },
              ],
            },
            reinstall: {
              available: true,
              price: "8.75",
              allowed: false,
              used: null,
              maximum: null,
              message: "可以购买重装次数",
            },
          },
        };
      if (path.endsWith("/addons/flow") && options?.method === "POST")
        return { status: 200, data: { invoiceid: 91 } };
      if (path.endsWith("/addons/reinstall") && options?.method === "POST")
        return { status: 200, data: { invoiceid: 92 } };
      if (path === "/hosts/41/presentation") {
        const data = serviceDetailFixture();
        data.presentation.nat = true;
        return { status: 200, data };
      }
      if (path === "/hosts/41/panel")
        return {
          status: 200,
          data: {
            ...servicePanelFixture(),
            areas: [{ key: "nat_acl", name: "NAT 转发", renderer: "cloud" }],
          },
        };
      if (path === "/hosts/41")
        return {
          status: 200,
          data: {
            host: {
              id: 41,
              type: "dcimcloud",
              domainstatus: "Active",
              config_option: [],
              custom_field: [],
            },
          },
        };
      if (path === "/hosts/41/nat")
        return {
          status: 200,
          data: {
            nat_acl: "192.0.2.1:2200",
            nat_web: "<script>window.leak()</script>",
          },
        };
      throw new Error(`Unexpected API ${path}`);
    },
  );
});
describe("existing addon order contracts", () => {
  it("displays actual usage/availability and buys a confirmed packet by fixed id then follows its invoice", async () => {
    const wrapper = mount(AddOnsPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("35.50 GB");
    expect(wrapper.text()).toContain("19.25");
    expect(wrapper.text()).toContain("4 GB");
    expect(
      wrapper
        .findAll("button")
        .find((button) => button.text() === "暂不可售")!
        .attributes("disabled"),
    ).toBeDefined();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "立即订购")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/addons/flow", {
      method: "POST",
      body: { packet_id: 51 },
    });
    expect(state.capture).toHaveBeenCalledWith({ invoiceid: 91 }, 200);
    expect(state.push).toHaveBeenCalledWith("/payment/91");
    wrapper.unmount();
  });
  it("sends no buy request when confirmation is cancelled or contact only has viewing permission", async () => {
    vi.mocked(confirmAction).mockResolvedValue(false);
    const wrapper = mount(AddOnsPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "立即订购")!
      .trigger("click");
    await flushPromises();
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "POST"),
    ).toHaveLength(0);
    state.permissions = ["products"];
    vi.mocked(confirmAction).mockResolvedValue(true);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "购买 1 次重装次数")!
      .trigger("click");
    await flushPromises();
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "POST"),
    ).toHaveLength(0);
    wrapper.unmount();
  });
  it("records order success for a contact without invoices instead of sending it to a forbidden payment screen", async () => {
    state.permissions = ["products", "orders"];
    const wrapper = mount(AddOnsPage, { global });
    await flushPromises();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "购买 1 次重装次数")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/addons/reinstall", {
      method: "POST",
      body: {},
    });
    expect(state.push).toHaveBeenCalledWith("/checkout/complete");
    wrapper.unmount();
  });
});
describe("NAT is projected as escaped text", () => {
  it("loads the existing NAT fields on demand without mounting supplier HTML", async () => {
    const wrapper = mount(ServiceDetailPage, { global });
    await flushPromises();
    expect(
      state.request.mock.calls.some((call) => call[0].endsWith("/nat")),
    ).toBe(false);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "读取连接信息")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/nat",
      expect.anything(),
    );
    expect(wrapper.text()).toContain("192.0.2.1:2200");
    expect(wrapper.text()).toContain("<script>window.leak()</script>");
    expect(wrapper.find("script").exists()).toBe(false);
    wrapper.unmount();
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
