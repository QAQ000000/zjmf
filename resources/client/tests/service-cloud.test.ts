import { confirmAction } from "../src/composables/useOverlay";
import { mount, flushPromises } from "@vue/test-utils";
import { reactive } from "vue";
import { beforeEach, describe, expect, it, vi } from "vitest";
import CloudPanelPage from "../src/pages/services/CloudPanelPage.vue";
const state = vi.hoisted(() => ({
  request: vi.fn(),
  permissions: ["products", "manageproducts"],
}));
const route = reactive({
  params: { id: "41" },
  query: { section: "snapshot" },
});
vi.mock("vue-router", () => ({ useRoute: () => route }));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: state.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    can: (permission: string) => state.permissions.includes(permission),
  }),
}));
const sections = [
  "snapshot",
  "security_groups",
  "setting",
  "nat_acl",
  "nat_web",
];
const actions = [
  "createSnap",
  "deleteSnap",
  "restoreSnap",
  "createBackup",
  "deleteBackup",
  "restoreBackup",
  "mountIso",
  "unmountIso",
  "setBootOrder",
  "createSecurityGroup",
  "delSecurityGroup",
  "createSecurityRule",
  "delSecurityRule",
  "linkSecurityGroup",
  "addNatAcl",
  "delNatAcl",
  "addNatWeb",
  "delNatWeb",
  "exitRescue",
];
const global = { stubs: { RouterLink: { template: "<a><slot/></a>" } } };
beforeEach(() => {
  vi.clearAllMocks();
  state.permissions = ["products", "manageproducts"];
  route.params.id = "41";
  route.query.section = "snapshot";
  vi.mocked(confirmAction).mockResolvedValue(true);
  state.request.mockImplementation(
    async (path: string, options?: { method?: string }) => {
      if (options?.method === "POST")
        return { status: 200, msg: "已提交", data: {} };
      if (path.endsWith("/module"))
        return {
          status: 200,
          data: sections.map((key) => ({
            type: "custom",
            function: key,
            name: key,
          })),
        };
      if (path.endsWith("/cloud/snapshot"))
        return {
          status: 200,
          data: {
            sections,
            actions,
            support_snap: true,
            support_backup: true,
            snap_num: 2,
            backup_num: 1,
            disk: [{ id: 91, name: "系统盘", size: 40 }],
            list: [
              {
                id: 101,
                name: "<script>snapshot()</script>",
                type: "snap",
                status: "ready",
                create_time: 1800000000,
              },
              {
                id: 102,
                name: "每日备份",
                type: "backup",
                status: "ready",
                create_time: 1800000000,
              },
              {
                id: 103,
                name: "未知设备备份",
                type: "device-unknown",
                status: "ready",
                create_time: 1800000000,
              },
            ],
          },
        };
      if (path.endsWith("/cloud/nat_acl"))
        return {
          status: 200,
          data: {
            sections,
            actions,
            nat_host_ip: "192.0.2.1",
            list: [
              {
                id: 111,
                name: "SSH",
                ext_port: 2200,
                int_port: 22,
                protocol: 1,
              },
            ],
          },
        };
      if (path.endsWith("/cloud/nat_web"))
        return {
          status: 200,
          data: {
            sections,
            actions,
            nat_host_ip: "192.0.2.1",
            list: [
              {
                id: 121,
                domain: "<img src=x onerror=alert(1)>",
                ext_port: 80,
                int_port: 8080,
              },
            ],
          },
        };
      if (path.endsWith("/cloud/security_groups"))
        return {
          status: 200,
          data: {
            sections,
            actions,
            used: 51,
            list: [{ id: 51, name: "Default", description: "Owned group" }],
            protocols: [{ name: "自定义 TCP", value: "tcp", port: "" }],
          },
        };
      if (path.endsWith("/cloud/security-groups/51/rules"))
        return {
          status: 200,
          data: {
            list: [
              {
                id: 61,
                port: "22",
                ip: "0.0.0.0/0",
                protocol: "tcp",
                direction: "ingress",
                description: "SSH",
                priority: 100,
                action: "allow",
              },
            ],
          },
        };
      if (path.endsWith("/cloud/setting"))
        return {
          status: 200,
          data: {
            sections,
            actions,
            iso: 81,
            iso_name: "Rescue ISO",
            bootorder: "cdn",
            iso2: [
              { id: 81, name: "Rescue ISO" },
              { id: 82, name: "Linux ISO" },
            ],
          },
        };
      throw new Error(`Unexpected API ${path}`);
    },
  );
});
async function page(section = "snapshot") {
  route.query.section = section;
  const wrapper = mount(CloudPanelPage, { global });
  await flushPromises();
  return wrapper;
}
const writes = () =>
  state.request.mock.calls.filter((call) => call[1]?.method === "POST");

describe("fixed JSON cloud sections", () => {
  it("escapes snapshot names, explicitly confirms destructive restore/delete and preserves the right action/id", async () => {
    const wrapper = await page();
    expect(wrapper.text()).toContain("<script>snapshot()</script>");
    expect(wrapper.find("script").exists()).toBe(false);
    expect(
      wrapper
        .findAll("tbody tr")
        .find((row) => row.text().includes("未知设备备份"))!
        .find("button")
        .exists(),
    ).toBe(false);
    vi.mocked(confirmAction).mockResolvedValue(false);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "恢复")!
      .trigger("click");
    await flushPromises();
    expect(writes()).toHaveLength(0);
    vi.mocked(confirmAction).mockResolvedValue(true);
    const backupRow = wrapper
      .findAll("tbody tr")
      .find((row) => row.text().includes("每日备份"))!;
    await backupRow
      .findAll("button")
      .find((button) => button.text() === "恢复")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/restoreBackup",
      { method: "POST", body: { id: 102 } },
    );
    expect(confirmAction).toHaveBeenLastCalledWith(
      expect.objectContaining({
        message: expect.stringContaining("数据将被覆盖"),
      }),
    );
    await wrapper
      .findAll("tbody tr")[0]!
      .findAll("button")
      .find((button) => button.text() === "删除")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/deleteSnap",
      { method: "POST", body: { id: 101 } },
    );
    wrapper.unmount();
  });
  it("products-only contact has read access but no mutation form or request", async () => {
    state.permissions = ["products"];
    const wrapper = await page();
    expect(wrapper.text()).toContain("修改需要产品管理权限");
    expect(wrapper.find("form").exists()).toBe(false);
    expect(
      wrapper
        .findAll("button")
        .some((button) => ["恢复", "删除", "创建"].includes(button.text())),
    ).toBe(false);
    expect(writes()).toHaveLength(0);
    wrapper.unmount();
  });
  it("creates NAT forwarding with the exact native port/protocol fields and keeps shared domains literal", async () => {
    const wrapper = await page("nat_acl");
    const inputs = wrapper.findAll("form input");
    await inputs[0]!.setValue("HTTPS");
    await inputs[1]!.setValue(0);
    await inputs[2]!.setValue(443);
    await wrapper.find("form select").setValue(3);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/addNatAcl",
      {
        method: "POST",
        body: { name: "HTTPS", ext_port: 0, int_port: 443, protocol: 3 },
      },
    );
    await wrapper
      .findAll("nav button")
      .find((button) => button.text() === "共享建站")!
      .trigger("click");
    await flushPromises();
    expect(wrapper.text()).toContain("<img src=x onerror=alert(1)>");
    expect(wrapper.find("img").exists()).toBe(false);
    wrapper.unmount();
  });
  it("binds security rules to the selected owned group and sends both ids on rule deletion", async () => {
    const wrapper = await page("security_groups");
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "查看规则")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/security-groups/51/rules",
    );
    await wrapper
      .findAll(".cloud-rules button")
      .find((button) => button.text() === "删除")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/delSecurityRule",
      { method: "POST", body: { id: 61, group: 51 } },
    );
    wrapper.unmount();
  });
  it("uses returned ISO ids and an explicit editable boot order instead of invented provider options", async () => {
    const wrapper = await page("setting");
    expect(wrapper.text()).toContain("Rescue ISO");
    await wrapper.find("form select").setValue("82");
    await wrapper.findAll("form")[0]!.trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/mountIso",
      { method: "POST", body: { id: 82 } },
    );
    await wrapper.findAll("form")[1]!.find("input").setValue("ndc");
    await wrapper.findAll("form")[1]!.trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/setBootOrder",
      { method: "POST", body: { id: "ndc" } },
    );
    wrapper.unmount();
  });
  it("creates a snapshot from a returned disk id and a user supplied name", async () => {
    const wrapper = await page();
    await wrapper.find("form select").setValue("snap");
    await wrapper.find("form input").setValue("Before upgrade");
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/createSnap",
      { method: "POST", body: { id: 91, name: "Before upgrade" } },
    );
    wrapper.unmount();
  });
  it("adds a security rule with the declared protocol and explicit provider direction and policy", async () => {
    const wrapper = await page("security_groups");
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "查看规则")!
      .trigger("click");
    await flushPromises();
    const form = wrapper.find(".rule-form"),
      inputs = form.findAll("input");
    await inputs[0]!.setValue("ingress");
    await inputs[1]!.setValue("443");
    await inputs[8]!.setValue("allow");
    await form.trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/createSecurityRule",
      {
        method: "POST",
        body: {
          id: 51,
          port: "443",
          ip: "0.0.0.0/0",
          protocol: "tcp",
          direction: "ingress",
          description: "",
          start_port: 0,
          end_port: 0,
          start_ip: "",
          end_ip: "",
          priority: 100,
          action: "allow",
        },
      },
    );
    wrapper.unmount();
  });
  it("creates shared website mapping using only the fixed domain and port contract", async () => {
    const wrapper = await page("nat_web"),
      inputs = wrapper.findAll("form input");
    await inputs[0]!.setValue("www.example.test");
    await inputs[1]!.setValue(443);
    await inputs[2]!.setValue(8443);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith(
      "/hosts/41/cloud/actions/addNatWeb",
      {
        method: "POST",
        body: { domain: "www.example.test", ext_port: 443, int_port: 8443 },
      },
    );
    wrapper.unmount();
  });
  it("ignores a previous section response after navigating to a different service", async () => {
    let finish!: (data: unknown) => void;
    state.request
      .mockImplementationOnce(async () => ({
        status: 200,
        data: [{ type: "custom", function: "snapshot" }],
      }))
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            finish = resolve;
          }),
      );
    const wrapper = mount(CloudPanelPage, { global });
    await flushPromises();
    route.params.id = "42";
    await flushPromises();
    finish({
      status: 200,
      data: {
        sections,
        actions,
        list: [{ id: 101, name: "Old service secret", type: "snap" }],
      },
    });
    await flushPromises();
    expect(wrapper.text()).not.toContain("Old service secret");
    wrapper.unmount();
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
