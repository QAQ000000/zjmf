import { effectScope, ref } from "vue";
import { flushPromises } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useServiceDetail } from "../src/composables/useServiceDetail";
import {
  serviceDetailFixture,
  servicePanelFixture,
} from "./service-detail-fixtures";
const state = vi.hoisted(() => ({ request: vi.fn() }));
vi.mock("../src/api/http", async (original) => ({
  ...(await original<typeof import("../src/api/http")>()),
  request: state.request,
}));
const ok = (data: unknown) => ({ status: 200, data });
let scope: ReturnType<typeof effectScope>;
function open() {
  scope = effectScope();
  return scope.run(() => useServiceDetail(ref("41")))!;
}
beforeEach(() => {
  vi.clearAllMocks();
  const panel = { ...servicePanelFixture(), power: true };
  state.request.mockImplementation(async (path: string) =>
    path.endsWith("/presentation")
      ? ok(serviceDetailFixture())
      : path.endsWith("/panel")
        ? ok(panel)
        : ok({ status: "on" }),
  );
});
afterEach(() => {
  scope?.stop();
  vi.useRealTimers();
});
describe("service reads only accept the newest response", () => {
  it("ignores an older same-host panel result when a newer refresh completes first", async () => {
    const resource = open();
    await flushPromises();
    let resolveOld!: (value: unknown) => void;
    let oldSignal!: AbortSignal;
    state.request.mockImplementationOnce(
      (_path: string, options: { signal: AbortSignal }) => {
        oldSignal = options.signal;
        return new Promise((resolve) => {
          resolveOld = resolve;
        });
      },
    );
    const old = resource.loadPanel();
    await resource.loadPanel();
    expect(oldSignal.aborted).toBe(true);
    resolveOld(
      ok({
        ...servicePanelFixture(),
        controls: [{ type: "default", function: "off", name: "过时关机" }],
      }),
    );
    await old;
    expect(resource.panel.value!.controls).toEqual([]);
    expect(resource.panelLoading.value).toBe(false);
    expect(resource.data.value!.host.domain).toBe("service-41");
  });
  it("a stale panel failure cannot replace a successful newer result", async () => {
    const resource = open();
    await flushPromises();
    let rejectOld!: (error: Error) => void;
    state.request.mockImplementationOnce(
      () =>
        new Promise((_, reject) => {
          rejectOld = reject;
        }),
    );
    const old = resource.loadPanel();
    await resource.loadPanel();
    rejectOld(new Error("过时模块错误"));
    await old;
    expect(resource.panelError.value).toBe("");
    expect(resource.panel.value!.power).toBe(true);
  });
  it("invalidates an old power response when capabilities are refreshed", async () => {
    const resource = open();
    await flushPromises();
    let finishOld!: (value: unknown) => void;
    let oldSignal!: AbortSignal;
    state.request.mockImplementationOnce(
      (_path: string, options: { signal: AbortSignal }) => {
        oldSignal = options.signal;
        return new Promise((resolve) => {
          finishOld = resolve;
        });
      },
    );
    const old = resource.powerStatus();
    await resource.loadPanel();
    await resource.powerStatus();
    finishOld(ok({ status: "off", des: "旧状态" }));
    await old;
    expect(oldSignal.aborted).toBe(true);
    expect(resource.power.value).toBe("on");
    expect(resource.powerDescription.value).not.toBe("旧状态");
  });
});
describe("power progress polling is bounded by the active service scope", () => {
  it("refreshes only after an operation and stops after reaching a stable state", async () => {
    vi.useFakeTimers();
    const resource = open();
    await flushPromises();
    expect(
      state.request.mock.calls.some(([path]) => path.endsWith("/status")),
    ).toBe(false);
    state.request
      .mockResolvedValueOnce(ok({ status: "process" }))
      .mockResolvedValueOnce(ok({ status: "on" }));
    await resource.refreshPowerAfterAction();
    await vi.advanceTimersByTimeAsync(3000);
    expect(resource.power.value).toBe("on");
    const count = state.request.mock.calls.length;
    await vi.advanceTimersByTimeAsync(120000);
    expect(state.request.mock.calls).toHaveLength(count);
  });
  it("cancels scheduled progress reads when the detail scope is disposed", async () => {
    vi.useFakeTimers();
    const resource = open();
    await flushPromises();
    state.request.mockResolvedValueOnce(ok({ status: "process" }));
    await resource.refreshPowerAfterAction();
    scope.stop();
    const count = state.request.mock.calls.length;
    await vi.advanceTimersByTimeAsync(120000);
    expect(state.request.mock.calls).toHaveLength(count);
  });
});
