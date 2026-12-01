import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { reactive } from "vue";
import CloudPanelPage from "@/pages/services/CloudPanelPage.vue";
import ServiceChartsPage from "@/pages/services/ServiceChartsPage.vue";
import ServiceLifecyclePage from "@/pages/services/ServiceLifecyclePage.vue";
import ServiceOperationPage from "@/pages/services/ServiceOperationPage.vue";

const state = vi.hoisted(() => ({ request: vi.fn() }));
const route = reactive({
  params: { id: "41", operation: "password", lifecycle: "reinstall-status" },
  query: { section: "nat_web" },
});
vi.mock("vue-router", () => ({ useRoute: () => route }));
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: state.request,
}));
vi.mock("@/stores/auth", () => ({ useAuthStore: () => ({ can: () => true }) }));
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };
const wrappers: VueWrapper[] = [];
beforeEach(() => {
  state.request.mockReset();
  route.params.id = "41";
  state.request.mockImplementation(async (path: string) => {
    if (path === "/hosts/41/cloud/snapshot")
      return {
        status: 200,
        data: {
          sections: ["snapshot", "setting"],
          actions: [],
          list: [],
          disk: [],
          support_snap: false,
          support_backup: false,
        },
      };
    if (path === "/hosts/41/cloud/setting")
      return {
        status: 200,
        data: {
          sections: ["snapshot", "setting"],
          actions: [],
          iso2: [],
          bootorder: "disk",
        },
      };
    if (path === "/hosts/41/module/charts")
      return {
        status: 200,
        data: {
          unit: "%",
          chart_type: "area",
          label: ["CPU"],
          list: [[{ time: "2026-12-01 12:00:00", value: 20 }]],
        },
      };
    if (path === "/hosts/41/billing")
      return {
        status: 200,
        data: { list: [], total: 0, currency: { prefix: "¥", suffix: "元" } },
      };
    if (path === "/hosts/41/logs")
      return {
        status: 200,
        data: {
          list: [
            {
              id: 1,
              description: "当前产品操作日志",
              create_time: 1800000000,
              ipaddr: "192.0.2.41",
            },
          ],
          count: 1,
        },
      };
    throw new Error(`Unexpected embedded panel request: ${path}`);
  });
});
afterEach(() => wrappers.splice(0).forEach((wrapper) => wrapper.unmount()));

describe("existing service workflows embedded in one detail shell", () => {
  it("reuses discovered cloud areas, follows the parent section and omits duplicate page navigation", async () => {
    const wrapper = mount(CloudPanelPage, {
      props: {
        embedded: true,
        section: "snapshot",
        capabilities: [
          { type: "custom", function: "snapshot" },
          { type: "custom", function: "setting" },
        ],
      },
      global,
    });
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find("header").exists()).toBe(false);
    expect(wrapper.find("nav").exists()).toBe(false);
    expect(wrapper.text()).toContain("快照配额");
    expect(
      state.request.mock.calls.some(([path]) => path === "/hosts/41/module"),
    ).toBe(false);
    expect(state.request.mock.calls[0]![0]).toBe("/hosts/41/cloud/snapshot");
    await wrapper.setProps({ section: "setting" });
    await flushPromises();
    expect(state.request.mock.calls.at(-1)![0]).toBe("/hosts/41/cloud/setting");
    expect(wrapper.text()).toContain("启动与 ISO");
    expect(
      state.request.mock.calls.some(
        ([path]) => path === "/hosts/41/cloud/nat_web",
      ),
    ).toBe(false);
  });

  it("reuses discovered chart definitions without a second module request", async () => {
    const wrapper = mount(ServiceChartsPage, {
      props: {
        embedded: true,
        capabilities: [
          {
            function: "module_chart",
            select: [{ type: "cpu", title: "CPU", select: [] }],
          },
        ],
      },
      global,
    });
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find("header").exists()).toBe(false);
    expect(wrapper.find('svg[role="img"]').exists()).toBe(true);
    expect(state.request.mock.calls.map(([path]) => path)).toEqual([
      "/hosts/41/module/charts",
    ]);
  });

  it("uses the embedded billing selection instead of the standalone route lifecycle", async () => {
    const wrapper = mount(ServiceLifecyclePage, {
      props: { embedded: true, lifecycle: "billing" },
      global,
    });
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find("header").exists()).toBe(false);
    expect(wrapper.text()).toContain("仅显示当前服务的付款和余额使用记录");
    expect(state.request.mock.calls.map(([path]) => path)).toEqual([
      "/hosts/41/billing",
    ]);
    expect(wrapper.text()).not.toContain("自动刷新任务状态");
  });

  it("renders operation logs within the shell without creating another page header or password workflow", async () => {
    const wrapper = mount(ServiceOperationPage, {
      props: { embedded: true, operation: "logs" },
      global,
    });
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find("header").exists()).toBe(false);
    expect(wrapper.text()).toContain("当前产品操作日志");
    expect(wrapper.find('input[type="password"]').exists()).toBe(false);
    expect(state.request.mock.calls.map(([path]) => path)).toEqual([
      "/hosts/41/logs",
    ]);
  });
});
