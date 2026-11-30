import { confirmAction } from "../src/composables/useOverlay";
import { mount, flushPromises } from "@vue/test-utils";
import { reactive } from "vue";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import ServiceLifecyclePage from "../src/pages/services/ServiceLifecyclePage.vue";
import ServiceOperationPage from "../src/pages/services/ServiceOperationPage.vue";
import {
  partitionInput,
  reinstallBody,
  reinstallPolling,
  reinstallProgress,
} from "../src/modules/services/lifecycle";
const state = vi.hoisted(() => ({ request: vi.fn(), can: vi.fn() }));
const route = reactive({
  params: { id: "41", lifecycle: "reinstall-status", operation: "reinstall" },
});
vi.mock("vue-router", () => ({ useRoute: () => route }));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({ can: state.can }),
}));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: state.request,
}));
const global = { stubs: { RouterLink: { template: "<a><slot/></a>" } } };
const task = {
  task_type: 0,
  progress: 45,
  step: "安装系统",
  disk_info: ["disk0"],
  disk_check: [],
};
beforeEach(() => {
  vi.clearAllMocks();
  route.params.lifecycle = "reinstall-status";
  state.can.mockReturnValue(true);
  vi.mocked(confirmAction).mockResolvedValue(true);
  state.request.mockImplementation(async (path: string) => {
    if (path === "/hosts/41/reinstall/status")
      return {
        status: 200,
        data: { task, pending: true, can_cancel: true, can_resume: true },
      };
    if (path === "/hosts/41/reinstall/options")
      return {
        status: 200,
        data: {
          os: [{ os_id: 32, name: "Debian 12", group_name: "Linux" }],
          dedicated: true,
        },
      };
    return { status: 200, msg: "操作已提交", data: {} };
  });
});
afterEach(() => vi.useRealTimers());
describe("real reinstall task lifecycle", () => {
  it("requires explicit cancellation confirmation and stops polling when unmounted", async () => {
    vi.useFakeTimers();
    const wrapper = mount(ServiceLifecyclePage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("45%");
    expect(wrapper.text()).toContain("安装系统");
    vi.mocked(confirmAction).mockResolvedValue(false);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "取消当前任务")!
      .trigger("click");
    await flushPromises();
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "POST"),
    ).toHaveLength(0);
    vi.mocked(confirmAction).mockResolvedValue(true);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "取消当前任务")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/reinstall/cancel", {
      method: "POST",
      body: {},
    });
    wrapper.unmount();
    const count = state.request.mock.calls.length;
    await vi.advanceTimersByTimeAsync(30000);
    expect(state.request).toHaveBeenCalledTimes(count);
  });
  it("bounds automatic requests and permits a manual restart", async () => {
    vi.useFakeTimers();
    const wrapper = mount(ServiceLifecyclePage, { global });
    await flushPromises();
    for (let i = 0; i < reinstallPolling.maximum + 2; i++) {
      await vi.advanceTimersByTimeAsync(reinstallPolling.interval);
      await flushPromises();
    }
    expect(
      state.request.mock.calls.filter((call) => call[0].endsWith("/status")),
    ).toHaveLength(reinstallPolling.maximum);
    expect(wrapper.text()).toContain("自动刷新已暂停");
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "刷新")!
      .trigger("click");
    await flushPromises();
    expect(state.request).toHaveBeenCalledTimes(reinstallPolling.maximum + 1);
    wrapper.unmount();
  });
  it("preserves explicit JSON partition structure", async () => {
    const wrapper = mount(ServiceLifecyclePage, { global });
    await flushPromises();
    await wrapper.find("textarea").setValue('{"disk":0,"part":[1,2]}');
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/reinstall/resume", {
      method: "POST",
      body: { disk_part: { disk: 0, part: [1, 2] } },
    });
    wrapper.unmount();
  });
  it("viewing-only contacts cannot cancel or resume tasks and cannot read billing without invoices", async () => {
    state.can.mockReturnValue(false);
    const wrapper = mount(ServiceLifecyclePage, { global });
    await flushPromises();
    expect(wrapper.find("textarea").exists()).toBe(false);
    expect(
      wrapper
        .findAll("button")
        .some((button) => button.text() === "取消当前任务"),
    ).toBe(false);
    wrapper.unmount();
    route.params.lifecycle = "billing";
    state.request.mockClear();
    const billing = mount(ServiceLifecyclePage, { global });
    await flushPromises();
    expect(billing.text()).toContain("没有账单查看权限");
    expect(state.request).not.toHaveBeenCalled();
    billing.unmount();
  });
  it("offers dedicated partition controls and forwards every selected field", async () => {
    const wrapper = mount(ServiceOperationPage, { global });
    await flushPromises();
    expect(wrapper.text()).toContain("专用服务器分区设置");
    const selects = wrapper.findAll("select");
    await selects[1]!.setValue("1");
    await selects[2]!.setValue("1");
    const numbers = wrapper.findAll("input[type=number]");
    await numbers[0]!.setValue("2222");
    await numbers[1]!.setValue("2");
    await numbers[2]!.setValue("9");
    await wrapper
      .findAll("input[type=password]")[0]!
      .setValue("SyntheticPass1!");
    await wrapper
      .findAll("input[type=password]")[1]!
      .setValue("SyntheticPass1!");
    await wrapper.findAll("input[type=checkbox]").at(-1)!.setValue(true);
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/module/reinstall", {
      method: "PUT",
      body: expect.objectContaining({
        os_id: 32,
        dcim: expect.objectContaining({
          part_type: 1,
          disk: 2,
          action: 1,
          mcon: 9,
          port: 2222,
        }),
      }),
    });
    wrapper.unmount();
  });
});
describe("partition and progress normalization", () => {
  it("rejects malformed/empty partition input and clamps non-finite progress", () => {
    for (const value of ["", "null", "true", "[]", "not-json"])
      expect(() => partitionInput(value)).toThrow();
    expect(partitionInput('"sda1"')).toBe("sda1");
    expect(reinstallProgress(-1)).toBe(0);
    expect(reinstallProgress("145%")).toBe(100);
    expect(
      reinstallBody({
        osId: 1,
        password: "p",
        port: 22,
        formatData: false,
        partType: 0,
        disk: 0,
        action: 0,
        mcon: "",
        checkDiskSize: false,
      }).dcim.check_disk_size,
    ).toBe(0);
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
