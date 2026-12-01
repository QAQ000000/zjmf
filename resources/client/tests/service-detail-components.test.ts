import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import ServiceOverview from "@/components/services/ServiceOverview.vue";
import ServiceSummary from "@/components/services/ServiceSummary.vue";
import type { ServiceDetail } from "@/modules/services/presentation";

const state = vi.hoisted(() => ({
  request: vi.fn(),
  permissions: ["products", "manageproducts"],
}));
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: state.request,
}));
vi.mock("@/stores/auth", () => ({
  useAuthStore: () => ({
    can: (permission: string) => state.permissions.includes(permission),
    bootstrap: {
      currency: { prefix: "¥" },
      labels: { billing_cycle: { monthly: "月付" } },
    },
  }),
}));
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };
const wrappers: VueWrapper[] = [];
function detail(
  kind: ServiceDetail["presentation"]["kind"] = "dcimcloud",
): ServiceDetail {
  return {
    host: {
      id: 41,
      type: kind,
      product_name: "审计服务",
      domain: "owned.example.test",
      dedicatedip: "192.0.2.41",
      assignedips: [],
      domainstatus: "Active",
      password: "private-fixture",
      username: "root",
      os: "Debian 12",
      remark: "生产服务",
      amount: "40.00",
      billingcycle: "monthly",
      nextduedate: 1800000000,
      regdate: 1795000000,
      initiative_renew: 0,
      bwlimit: 100,
      bwusage: 40,
      config_option: Array.from({ length: 6 }, (_, index) => ({
        key: `配置 ${index + 1}`,
        value: `值 ${index + 1}`,
      })),
      custom_field: [],
    },
    presentation: {
      kind,
      label: "产品详情",
      module_candidate: true,
      downloads: false,
      usage: false,
      addons: false,
      nat: false,
      main: [],
      actions: {
        renew: true,
        upgrade_configuration: false,
        upgrade_product: false,
        cancel: true,
        auto_renew: true,
        transfer: true,
      },
    },
  };
}
function overview(extra: Record<string, unknown> = {}) {
  const wrapper = mount(ServiceOverview, {
    props: { detail: detail(), main: [], ...extra },
    global,
  });
  wrappers.push(wrapper);
  return wrapper;
}
beforeEach(() => {
  state.request.mockReset();
  state.permissions = ["products", "manageproducts"];
});
afterEach(() => {
  wrappers.splice(0).forEach((wrapper) => wrapper.unmount());
});

describe("product-specific service summary and overview", () => {
  it("shows four configuration rows first and makes the remainder an accessible expandable region", async () => {
    const wrapper = overview();
    const first = wrapper.get(
      "[data-config-options] .service-overview__configuration",
    );
    expect(first.findAll("dt")).toHaveLength(4);
    expect(first.text()).toContain("配置 4");
    expect(first.text()).not.toContain("配置 5");
    const more = wrapper.get(".service-overview__more");
    expect(more.attributes("aria-hidden")).toBe("true");
    expect(more.attributes("inert")).toBeDefined();
    const toggle = wrapper
      .findAll("button")
      .find((button) => button.text() === "查看更多信息")!;
    await toggle.trigger("click");
    expect(more.classes()).toContain("service-overview__more--expanded");
    expect(more.attributes("aria-hidden")).toBe("false");
    expect(more.attributes("inert")).toBeUndefined();
    expect(toggle.attributes("aria-expanded")).toBe("true");
    expect(toggle.text()).toBe("收起更多信息");
    expect(more.text()).toContain("配置 6");
    await toggle.trigger("click");
    expect(more.attributes("aria-hidden")).toBe("true");
  });

  it("omits NAT for a product without the capability and does not request its data", async () => {
    const wrapper = overview();
    await flushPromises();
    expect(wrapper.text()).not.toContain("NAT 连接信息");
    expect(state.request).not.toHaveBeenCalled();
  });

  it("fetches NAT only on demand, aborts on a host change and ignores the stale response", async () => {
    let finish!: (value: unknown) => void;
    state.request.mockReturnValueOnce(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const wrapper = overview({ natAvailable: true });
    expect(state.request).not.toHaveBeenCalled();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "读取连接信息")!
      .trigger("click");
    const oldSignal = state.request.mock.calls[0]![1].signal as AbortSignal;
    const next = detail();
    next.host.id = 42;
    await wrapper.setProps({ detail: next });
    expect(oldSignal.aborted).toBe(true);
    finish({
      status: 200,
      data: {
        nat_acl: "old-host-private-address",
        nat_web: "old-host.example.test",
      },
    });
    await flushPromises();
    expect(wrapper.text()).not.toContain("old-host");
    state.request.mockResolvedValueOnce({
      status: 200,
      data: {
        nat_acl: "192.0.2.42:2200",
        nat_web: "<script>window.escape()</script>",
      },
    });
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "读取连接信息")!
      .trigger("click");
    await flushPromises();
    expect(state.request.mock.calls[1]![0]).toBe("/hosts/42/nat");
    expect(wrapper.text()).toContain("192.0.2.42:2200");
    expect(wrapper.text()).toContain("<script>window.escape()</script>");
    expect(wrapper.find("script").exists()).toBe(false);
  });

  it("aborts NAT on unmount and never consumes its late payload", async () => {
    let finish!: (value: unknown) => void;
    state.request.mockReturnValueOnce(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const wrapper = overview({ natAvailable: true });
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "读取连接信息")!
      .trigger("click");
    const signal = state.request.mock.calls[0]![1].signal as AbortSignal;
    wrappers.pop();
    wrapper.unmount();
    const read = vi.fn(() => ({ nat_acl: "late", nat_web: "late" }));
    finish({
      status: 200,
      get data() {
        return read();
      },
    });
    await flushPromises();
    expect(signal.aborted).toBe(true);
    expect(read).not.toHaveBeenCalled();
    expect(state.request).toHaveBeenCalledTimes(1);
  });

  it.each(["ssl", "software"] as const)(
    "never offers server credentials for %s",
    (kind) => {
      const wrapper = mount(ServiceSummary, {
        props: { detail: detail(kind) },
        global,
      });
      wrappers.push(wrapper);
      expect(
        wrapper
          .findAll("button")
          .some((button) => button.text().includes("登录信息")),
      ).toBe(false);
      expect(wrapper.text()).not.toContain("private-fixture");
      expect(wrapper.find(".service-summary__facts").exists()).toBe(false);
    },
  );

  it("shows infrastructure identity and emits local summary actions while respecting management permissions", async () => {
    const wrapper = mount(ServiceSummary, {
      props: { detail: detail() },
      global,
    });
    wrappers.push(wrapper);
    expect(wrapper.text()).toContain("Debian 12");
    expect(wrapper.text()).toContain("月付");
    await wrapper
      .findAll("button")
      .find((button) => button.text().includes("登录信息"))!
      .trigger("click");
    await wrapper.get('[aria-label="修改备注"]').trigger("click");
    expect(wrapper.emitted("connection")).toHaveLength(1);
    expect(wrapper.emitted("editRemark")).toHaveLength(1);
    state.permissions = ["products"];
    await wrapper.setProps({ detail: detail("software") });
    expect(wrapper.find('[aria-label="修改备注"]').exists()).toBe(false);
    expect(wrapper.text()).not.toContain("转移产品");
    expect(
      wrapper.findAll("button").some((button) => button.text() === "分类"),
    ).toBe(false);
  });

  it("interprets MySQL string flags correctly and emits auto-renew without reloading the detail", async () => {
    const value = detail();
    value.host.initiative_renew = "0" as unknown as number;
    const wrapper = overview({ detail: value });
    expect(wrapper.text()).toContain("已关闭");
    const button = wrapper
      .findAll("button")
      .find((item) => item.text() === "开启自动续费")!;
    await button.trigger("click");
    expect(wrapper.emitted("autoRenew")).toHaveLength(1);
    expect(state.request).not.toHaveBeenCalled();
    await wrapper.setProps({ busy: true });
    expect(button.attributes("disabled")).toBeDefined();
    await button.trigger("click");
    expect(wrapper.emitted("autoRenew")).toHaveLength(1);
    await wrapper.setProps({
      detail: {
        ...value,
        host: { ...value.host, initiative_renew: "1" as unknown as number },
      },
      busy: false,
    });
    expect(wrapper.text()).toContain("已开启");
  });

  it("shows read-only traffic independently of add-on sales and supports the actual module usage override", async () => {
    const value = detail();
    value.presentation.usage = true;
    const wrapper = overview({ detail: value });
    expect(value.presentation.addons).toBe(false);
    expect(wrapper.get("[data-service-usage]").text()).toContain("60.00 GB");
    expect(
      wrapper.get('[role="progressbar"]').attributes("aria-valuenow"),
    ).toBe("40");
    expect(wrapper.text()).not.toContain("立即订购");
    await wrapper.setProps({ usage: false });
    expect(wrapper.find("[data-service-usage]").exists()).toBe(false);
    value.presentation.usage = false;
    await wrapper.setProps({ detail: { ...value }, usage: true });
    expect(wrapper.find("[data-service-usage]").exists()).toBe(true);
  });
});
