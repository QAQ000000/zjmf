import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { reactive } from "vue";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import ServiceDetailPage from "../src/pages/services/ServiceDetailPage.vue";
import {
  serviceDetailFixture,
  servicePanelFixture,
} from "./service-detail-fixtures";

const state = vi.hoisted(() => ({
  request: vi.fn(),
  permissions: ["products", "manageproducts", "orders", "invoices"],
}));
const route = reactive({
  params: { id: "41" },
  query: {} as Record<string, unknown>,
});
const replace = vi.fn(async (to: { query: Record<string, unknown> }) => {
  route.query = { ...to.query };
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({ replace, push: replace }),
}));
vi.mock("../src/api/http", async (original) => ({
  ...(await original<typeof import("../src/api/http")>()),
  request: state.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    can: (permission: string) => state.permissions.includes(permission),
    bootstrap: {
      currency: { prefix: "￥", suffix: "元" },
      labels: { billing_cycle: { monthly: "月付" } },
    },
  }),
}));
const embedded = (name: string, attribute: string, props: string[] = []) => ({
  name,
  props: {
    embedded: Boolean,
    ...Object.fromEntries(props.map((name) => [name, null])),
  },
  template: `<section ${attribute} :data-embedded="String(embedded)"><slot />{{${props[0] ?? "embedded"}}}</section>`,
});
const global = {
  stubs: {
    teleport: true,
    RouterLink: {
      props: ["to"],
      template:
        "<a :href=\"typeof to === 'string' ? to : undefined\"><slot /></a>",
    },
    HostCategories: { template: "<div data-categories />" },
    CloudPanel: embedded("CloudPanel", "data-cloud-panel", [
      "section",
      "capabilities",
    ]),
    ChartsPanel: embedded("ChartsPanel", "data-charts-panel", ["capabilities"]),
    OperationPanel: embedded("OperationPanel", "data-operation-panel", [
      "operation",
    ]),
    LifecyclePanel: embedded("LifecyclePanel", "data-lifecycle-panel", [
      "lifecycle",
    ]),
    SslPanel: embedded("SslPanel", "data-ssl-panel"),
    CustomPanel: embedded("CustomPanel", "data-custom-panel", ["panelKey"]),
    AddOnsPanel: embedded("AddOnsPanel", "data-addons-panel"),
    CloudPanelPage: embedded("CloudPanelPage", "data-cloud-panel", [
      "section",
      "capabilities",
    ]),
    ServiceChartsPage: embedded("ServiceChartsPage", "data-charts-panel", [
      "capabilities",
    ]),
    ServiceOperationPage: embedded(
      "ServiceOperationPage",
      "data-operation-panel",
      ["operation"],
    ),
    ServiceLifecyclePage: embedded(
      "ServiceLifecyclePage",
      "data-lifecycle-panel",
      ["lifecycle"],
    ),
    SslPage: embedded("SslPage", "data-ssl-panel"),
    CustomPanelPage: embedded("CustomPanelPage", "data-custom-panel", [
      "panelKey",
    ]),
    AddOnsPage: embedded("AddOnsPage", "data-addons-panel"),
  },
};
let detail = serviceDetailFixture();
let panel = servicePanelFixture();
let wrapper: VueWrapper | undefined;
const ok = (data: unknown) => ({ status: 200, data });
const tabNames = () =>
  wrapper!.findAll('[role="tab"]').map((node) => node.text());
async function selectTab(name: string) {
  const tab = wrapper!
    .findAll('[role="tab"]')
    .find((node) => node.text() === name);
  expect(tab, `tab ${name} exists`).toBeDefined();
  await tab!.trigger("click");
  await flushPromises();
}
async function open() {
  wrapper = mount(ServiceDetailPage, { global });
  await flushPromises();
  return wrapper;
}
beforeEach(() => {
  vi.clearAllMocks();
  route.params.id = "41";
  route.query = {};
  state.permissions = ["products", "manageproducts", "orders", "invoices"];
  detail = serviceDetailFixture();
  panel = servicePanelFixture();
  state.request.mockImplementation(async (path: string) => {
    const hostId = Number(path.match(/^\/hosts\/(\d+)/)?.[1] ?? 41);
    if (path.endsWith("/presentation"))
      return ok(
        hostId === 41 ? detail : serviceDetailFixture("general", hostId),
      );
    if (path.endsWith("/panel")) return ok(panel);
    if (path.endsWith("/module/status"))
      return ok({ status: "on", des: "运行正常" });
    if (path.endsWith("/nat"))
      return ok({ nat_acl: "192.0.2.1:2200", nat_web: "example.test" });
    if (path.endsWith("/renew")) return ok({});
    if (path === "/host/remark") return ok({});
    throw new Error(`Unexpected API ${path}`);
  });
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
});

describe("product-specific detail navigation", () => {
  it.each([
    ["hostingaccount", "general"],
    ["server", "dedicated"],
    ["cloud", "cloud"],
    ["dcimcloud", "dcimcloud"],
    ["dcim", "dcim"],
    ["dcim", "bms"],
    ["software", "software"],
    ["cdn", "general"],
    ["other", "general"],
    ["ssl", "ssl"],
  ])(
    "%s renders its %s presentation without unrelated actions",
    async (type, kind) => {
      detail = serviceDetailFixture(kind);
      detail.host.type = type;
      detail.presentation.module_candidate = false;
      detail.presentation.addons =
        detail.presentation.usage =
        detail.presentation.downloads =
          false;
      detail.presentation.actions = {
        renew: false,
        upgrade_configuration: false,
        upgrade_product: false,
        cancel: false,
        auto_renew: false,
        transfer: false,
      };
      await open();
      expect(
        wrapper!.get("[data-service-kind]").attributes("data-service-kind"),
      ).toBe(kind);
      expect(tabNames()).not.toContain("控制面板");
      expect(wrapper!.text()).not.toContain("流量包 / 重装次数");
      expect(
        wrapper!
          .findAll("a")
          .some((link) => ["续费", "升降级", "申请取消"].includes(link.text())),
      ).toBe(false);
      expect(state.request.mock.calls.map(([path]) => path)).toEqual([
        "/hosts/41/presentation",
      ]);
      if (kind === "ssl")
        expect(wrapper!.find("[data-ssl-panel]").exists()).toBe(true);
    },
  );
  it("only displays declared downloads, add-ons and actions and still enforces contact permissions", async () => {
    detail.presentation.downloads = true;
    detail.presentation.addons = true;
    panel.controls = [{ type: "default", function: "on", name: "开机" }];
    state.permissions = ["products"];
    await open();
    expect(tabNames()).toContain("相关下载");
    expect(tabNames()).toContain("流量包 / 重装次数");
    expect(tabNames()).not.toContain("交易记录");
    expect(
      wrapper!
        .findAll("a")
        .some((link) => ["续费", "升降级", "申请取消"].includes(link.text())),
    ).toBe(false);
    await selectTab("控制面板");
    expect(
      wrapper!.findAll("button").some((button) => button.text() === "开机"),
    ).toBe(false);
    expect(
      state.request.mock.calls.some(([, options]) => options?.method === "PUT"),
    ).toBe(false);
  });
  it("does not show a NAT summary for a non-NAT cloud product", async () => {
    detail.presentation.nat = false;
    await open();
    expect(wrapper!.text()).not.toContain("NAT 连接信息");
    expect(
      state.request.mock.calls.some(([path]) => path.endsWith("/nat")),
    ).toBe(false);
  });
  it("renders a native cloud area once and excludes its isolated read-only duplicate", async () => {
    panel.areas = [
      { key: "snapshot", name: "快照 / 备份", renderer: "cloud" },
      { key: "vendor_info", name: "厂商说明", renderer: "readonly" },
    ];
    await open();
    expect(tabNames().filter((name) => name === "快照 / 备份")).toHaveLength(1);
    expect(wrapper!.text()).not.toContain("快照 / 备份 · 只读预览");
    expect(tabNames()).toContain("厂商说明");
    expect(wrapper!.find("[data-cloud-panel]").exists()).toBe(false);
    await selectTab("快照 / 备份");
    expect(wrapper!.get("[data-cloud-panel]").attributes("data-embedded")).toBe(
      "true",
    );
    expect(wrapper!.get("[data-cloud-panel]").text()).toContain("snapshot");
    expect(route.query.tab).toBe("cloud:snapshot");
    await selectTab("厂商说明");
    expect(wrapper!.get("[data-custom-panel]").text()).toContain("vendor_info");
  });
  it("keeps ordinary data and labels as text, and reveals only four configuration items initially", async () => {
    detail = serviceDetailFixture("software");
    detail.presentation.main = [
      { name: "授权域名", value: "<script>window.leak()</script>" },
    ];
    detail.host.config_option = Array.from({ length: 6 }, (_, index) => ({
      key: `配置${index + 1}`,
      value: `${index + 1} 核`,
    }));
    await open();
    expect(wrapper!.text()).toContain("<script>window.leak()</script>");
    expect(wrapper!.find("script").exists()).toBe(false);
    expect(wrapper!.text()).toContain("配置4");
    expect(
      wrapper!.get(".service-overview__more").attributes("aria-hidden"),
    ).toBe("true");
    expect(
      wrapper!.get(".service-overview__more").attributes("inert"),
    ).toBeDefined();
    await wrapper!
      .findAll("button")
      .find((node) => node.text() === "查看更多信息")!
      .trigger("click");
    expect(wrapper!.text()).toContain("配置6");
    expect(
      wrapper!.get(".service-overview__more").attributes("aria-hidden"),
    ).toBe("false");
  });
  it("does not let an unsupported query tab cause an API request or replace the product summary", async () => {
    route.query.tab = "cloud:nat_web";
    await open();
    expect(wrapper!.find("[data-cloud-panel]").exists()).toBe(false);
    expect(wrapper!.text()).toContain(detail.host.product_name);
    expect(
      state.request.mock.calls.some(
        ([path]) => path.includes("/cloud/") || path.endsWith("/nat"),
      ),
    ).toBe(false);
  });
});

describe("local loading and request lifetime", () => {
  it("keeps the product summary while module capabilities are still loading without flashing an empty result", async () => {
    let finish!: (data: unknown) => void;
    const original = state.request.getMockImplementation()!;
    state.request.mockImplementation((path: string, options: unknown) =>
      path.endsWith("/panel")
        ? new Promise((resolve) => {
            finish = resolve;
          })
        : original(path, options),
    );
    await open();
    expect(wrapper!.text()).toContain(detail.host.product_name);
    expect(wrapper!.find("[data-module-loading]").exists()).toBe(true);
    expect(wrapper!.text()).not.toContain("当前服务未开放控制操作");
    finish(ok(servicePanelFixture()));
    await flushPromises();
    expect(wrapper!.find("[data-module-loading]").exists()).toBe(false);
    expect(tabNames()).not.toContain("控制面板");
  });
  it("keeps actions disabled while refreshing and rejects the slower obsolete same-host response", async () => {
    panel.controls = [{ type: "default", function: "on", name: "开机" }];
    await open();
    await selectTab("控制面板");
    let finishOld!: (value: unknown) => void;
    state.request.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          finishOld = resolve;
        }),
    );
    await wrapper!
      .findAll("button")
      .find((node) => node.text() === "刷新控制面板")!
      .trigger("click");
    await flushPromises();
    expect(
      wrapper!
        .findAll("button")
        .find((node) => node.text() === "开机")!
        .attributes("disabled"),
    ).toBeDefined();
    panel = servicePanelFixture();
    await wrapper!
      .findAll("button")
      .find((node) => node.text() === "刷新控制面板")!
      .trigger("click");
    await flushPromises();
    finishOld(
      ok({
        ...servicePanelFixture(),
        controls: [{ type: "default", function: "on", name: "过时开机" }],
      }),
    );
    await flushPromises();
    expect(tabNames()).not.toContain("控制面板");
    expect(wrapper!.text()).not.toContain("过时开机");
    expect(wrapper!.text()).toContain(detail.host.product_name);
  });
  it("does not accept the initial A response after navigation A → B → A", async () => {
    let finishOld!: (data: unknown) => void;
    let first = true;
    let oldSignal: AbortSignal | undefined;
    const original = state.request.getMockImplementation()!;
    state.request.mockImplementation(
      (path: string, options?: { signal?: AbortSignal }) => {
        if (path === "/hosts/41/panel" && first) {
          first = false;
          oldSignal = options?.signal;
          return new Promise((resolve) => {
            finishOld = resolve;
          });
        }
        return original(path, options);
      },
    );
    await open();
    route.params.id = "42";
    await flushPromises();
    route.params.id = "41";
    await flushPromises();
    finishOld(
      ok({
        ...servicePanelFixture(),
        controls: [{ function: "on", name: "过时的开机操作" }],
      }),
    );
    await flushPromises();
    expect(oldSignal?.aborted).toBe(true);
    expect(tabNames()).not.toContain("控制面板");
    expect(wrapper!.text()).not.toContain("过时的开机操作");
  });
  it("aborts panel work on unmount and does not start status requests from its late response", async () => {
    let finish!: (data: unknown) => void;
    let signal: AbortSignal | undefined;
    const original = state.request.getMockImplementation()!;
    state.request.mockImplementation(
      (path: string, options?: { signal?: AbortSignal }) =>
        path.endsWith("/panel")
          ? new Promise((resolve) => {
              signal = options?.signal;
              finish = resolve;
            })
          : original(path, options),
    );
    await open();
    wrapper!.unmount();
    wrapper = undefined;
    finish(ok({ ...servicePanelFixture(), power: true }));
    await flushPromises();
    expect(signal?.aborted).toBe(true);
    expect(
      state.request.mock.calls.some(([path]) =>
        path.endsWith("/module/status"),
      ),
    ).toBe(false);
  });
  it("defers status until the control tab is activated and translates processing states", async () => {
    panel.power = true;
    panel.controls = [{ function: "on", name: "开机" }];
    const original = state.request.getMockImplementation()!;
    state.request.mockImplementation((path: string, options: unknown) =>
      path.endsWith("/module/status")
        ? Promise.resolve(ok({ status: "process", des: "正在应用操作" }))
        : original(path, options),
    );
    await open();
    expect(
      state.request.mock.calls.some(([path]) =>
        path.endsWith("/module/status"),
      ),
    ).toBe(false);
    await selectTab("控制面板");
    expect(wrapper!.text()).toContain("处理中");
    expect(wrapper!.text()).toContain("正在应用操作");
    expect(wrapper!.text()).not.toContain("电源状态：process");
  });
});

describe("detail mutations and embedded panel identity", () => {
  it("only commits the remark captured by the submitted request while editing is disabled", async () => {
    await open();
    await wrapper!.get('[aria-label="修改备注"]').trigger("click");
    const input = wrapper!.get<HTMLInputElement>("[data-service-remark]");
    await input.setValue("实际提交的备注");
    let finish!: (value: unknown) => void;
    state.request.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          finish = resolve;
        }),
    );
    await wrapper!.get('[role="dialog"] form').trigger("submit");
    expect(
      wrapper!.get("[data-service-remark]").attributes("disabled"),
    ).toBeDefined();
    expect(state.request).toHaveBeenLastCalledWith(
      "/host/remark",
      expect.objectContaining({
        method: "POST",
        body: { id: 41, remark: "实际提交的备注" },
      }),
    );
    // A queued input event may arrive after submission; it must not rewrite the
    // completed request's value in the persistent product summary.
    input.element.value = "尚未提交的后续输入";
    input.element.dispatchEvent(new Event("input", { bubbles: true }));
    await flushPromises();
    finish(ok({}));
    await flushPromises();
    expect(wrapper!.get(".service-summary__remark").text()).toContain(
      "实际提交的备注",
    );
    expect(wrapper!.get(".service-summary__remark").text()).not.toContain(
      "尚未提交的后续输入",
    );
    expect(
      state.request.mock.calls.filter(([path]) =>
        path.endsWith("/presentation"),
      ),
    ).toHaveLength(1);
  });
  it.each(["another tab", "another host"])(
    "ignores a delayed operation-submitted event after navigating to %s",
    async (navigation) => {
      panel.controls = [
        { type: "default", function: "reinstall", name: "重装系统" },
      ];
      route.query.tab = "reinstall";
      await open();
      const operation = wrapper!.findComponent({ name: "OperationPanel" });
      expect(operation.exists()).toBe(true);
      const submitted = operation.vm.$.vnode.props!.onSubmitted as (
        kind: string,
        hostId: string,
      ) => void;
      if (navigation === "another tab") route.query.tab = "logs";
      else {
        route.params.id = "42";
        route.query.tab = "overview";
      }
      await flushPromises();
      const expectedTab = route.query.tab;
      const requestsBefore = state.request.mock.calls.length;
      // Replays an already delivered listener, including a response reaching its
      // parent during a leave transition instead of the new active context.
      submitted("reinstall", "41");
      await flushPromises();
      expect(route.query.tab).toBe(expectedTab);
      expect(state.request.mock.calls).toHaveLength(requestsBefore);
    },
  );
  it("moves a successful reinstall from the current operation to this host's progress panel", async () => {
    panel.controls = [
      { type: "default", function: "reinstall", name: "重装系统" },
    ];
    route.query.tab = "reinstall";
    await open();
    wrapper!
      .findComponent({ name: "OperationPanel" })
      .vm.$emit("submitted", "reinstall", "41");
    await flushPromises();
    expect(route.query.tab).toBe("reinstall-status");
    expect(wrapper!.get("[data-lifecycle-panel]").text()).toContain(
      "reinstall-status",
    );
  });
  it("shows the trial auto-renew switch as unavailable without allowing a write", async () => {
    detail.host.billingcycle = "ontrial";
    (
      detail.presentation as typeof detail.presentation & {
        auto_renew_visible: boolean;
      }
    ).auto_renew_visible = true;
    detail.presentation.actions.auto_renew = false;
    await open();
    expect(wrapper!.text()).toContain("余额自动续费");
    const toggle = wrapper!
      .findAll("button")
      .find((button) => button.text().includes("自动续费"));
    expect(toggle).toBeDefined();
    expect(toggle!.attributes("disabled")).toBeDefined();
    await toggle!.trigger("click");
    expect(
      state.request.mock.calls.some(([, options]) => options?.method === "PUT"),
    ).toBe(false);
  });
});

describe("refreshed driver capabilities gate embedded content", () => {
  it.each([
    ["cloud:snapshot", "快照 / 备份", "[data-cloud-panel]"],
    ["charts", "资源监控", "[data-charts-panel]"],
    ["custom:vendor_info", "厂商说明", "[data-custom-panel]"],
  ])(
    "unmounts %s while discovery is pending or has failed, then retries locally",
    async (_tab, tabName, selector) => {
      panel.controls = [{ type: "default", function: "on", name: "开机" }];
      panel.chart_available = true;
      panel.charts = [{ type: "cpu", title: "CPU" }];
      panel.areas = [
        { key: "snapshot", name: "快照 / 备份", renderer: "cloud" },
        { key: "vendor_info", name: "厂商说明", renderer: "readonly" },
      ];
      await open();
      await selectTab(tabName);
      expect(wrapper!.find(selector).exists()).toBe(true);
      await selectTab("控制面板");
      let fail!: (error: Error) => void;
      state.request.mockImplementationOnce(
        () =>
          new Promise((_, reject) => {
            fail = reject;
          }),
      );
      await wrapper!
        .findAll("button")
        .find((button) => button.text() === "刷新控制面板")!
        .trigger("click");
      await flushPromises();
      await selectTab(tabName);
      expect(wrapper!.find(selector).exists()).toBe(false);
      expect(wrapper!.get("[data-service-panel]").attributes("aria-busy")).toBe(
        "true",
      );
      fail(new Error("供应商面板能力暂不可用"));
      await flushPromises();
      expect(wrapper!.find(selector).exists()).toBe(false);
      expect(wrapper!.text()).toContain("供应商面板能力暂不可用");
      await wrapper!
        .findAll("button")
        .find((button) => button.text() === "重新读取控制能力")!
        .trigger("click");
      await flushPromises();
      expect(wrapper!.find(selector).exists()).toBe(true);
      expect(wrapper!.get("[data-service-panel]").attributes("aria-busy")).toBe(
        "false",
      );
    },
  );
});
