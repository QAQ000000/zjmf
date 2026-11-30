import { defineComponent, nextTick, ref } from "vue";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createMemoryHistory, createRouter } from "vue-router";
import UiDialog from "../src/components/UiDialog.vue";
import OverlayHost from "../src/components/OverlayHost.vue";
import VerificationDialog from "../src/components/VerificationDialog.vue";
import {
  clearNotifications,
  confirmAction,
  disposeOverlays,
  toast,
  useOverlay,
} from "../src/composables/useOverlay";
import { request } from "../src/api/http";
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: vi.fn(),
}));
const wrappers: VueWrapper[] = [];
let app: HTMLElement;
function render(
  component: Parameters<typeof mount>[0],
  options: Parameters<typeof mount>[1] = {},
) {
  const wrapper = mount(component, { attachTo: app, ...options });
  wrappers.push(wrapper);
  return wrapper;
}
function key(value: string, shiftKey = false) {
  const event = new KeyboardEvent("keydown", {
    key: value,
    shiftKey,
    bubbles: true,
    cancelable: true,
  });
  document.activeElement?.dispatchEvent(event);
  return event;
}
const Harness = defineComponent({
  components: { UiDialog },
  setup() {
    return { open: ref(false), nested: ref(false), pending: ref(false) };
  },
  template: `<button id="trigger" @click="open=true">打开</button><UiDialog v-model:open="open" title="父级业务" initial-focus="#first" :pending="pending"><input id="first"/><button id="child-trigger" @click="nested=true">打开验证</button><button id="last">最后</button></UiDialog><UiDialog v-model:open="nested" title="二次验证" initial-focus="#nested-first"><input id="nested-first"/></UiDialog>`,
});
beforeEach(() => {
  disposeOverlays();
  vi.clearAllMocks();
  app = document.createElement("div");
  app.id = "app-overlay-fixture";
  document.body.append(app);
});
afterEach(async () => {
  for (const wrapper of wrappers.splice(0)) wrapper.unmount();
  await nextTick();
  disposeOverlays();
  app.remove();
  vi.useRealTimers();
});

describe("real teleported dialog lifecycle", () => {
  it("teleports to body, preserves background attributes, locks scroll and restores focus after closing", async () => {
    app.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "auto";
    document.body.style.paddingRight = "3px";
    const wrapper = render(Harness);
    const trigger = wrapper.get("#trigger").element as HTMLButtonElement;
    trigger.focus();
    await wrapper.get("#trigger").trigger("click");
    await flushPromises();
    expect(document.querySelector("[role=dialog]")).not.toBeNull();
    expect(app.contains(document.querySelector("[role=dialog]"))).toBe(false);
    expect(app.hasAttribute("inert")).toBe(true);
    expect(app.getAttribute("aria-hidden")).toBe("true");
    expect(document.body.style.overflow).toBe("hidden");
    expect(document.activeElement?.id).toBe("first");
    key("Escape");
    await flushPromises();
    expect(document.querySelector("[role=dialog]")).toBeNull();
    expect(app.hasAttribute("inert")).toBe(false);
    expect(app.getAttribute("aria-hidden")).toBe("false");
    expect(document.body.style.overflow).toBe("auto");
    expect(document.body.style.paddingRight).toBe("3px");
    expect(document.activeElement).toBe(trigger);
  });
  it("traps forward/reverse Tab and redirects attempted background focus into the active dialog", async () => {
    const wrapper = render(Harness);
    await wrapper.get("#trigger").trigger("click");
    await flushPromises();
    const dialog = document.querySelector<HTMLElement>("[role=dialog]")!,
      close = dialog.querySelector<HTMLButtonElement>(
        '[aria-label="关闭对话框"]',
      )!,
      last = document.getElementById("last")!;
    last.focus();
    expect(key("Tab").defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(close);
    expect(key("Tab", true).defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(last);
    (wrapper.get("#trigger").element as HTMLButtonElement).focus();
    expect(document.activeElement?.id).toBe("first");
  });
  it("only closes the top layer and restores the lower layer before the page", async () => {
    const wrapper = render(Harness);
    await wrapper.get("#trigger").trigger("click");
    await flushPromises();
    document.getElementById("child-trigger")!.focus();
    document.getElementById("child-trigger")!.click();
    await flushPromises();
    const roots = document.querySelectorAll<HTMLElement>(
      ".theme-dialog-backdrop",
    );
    expect(roots).toHaveLength(2);
    expect(roots[0]!.hasAttribute("inert")).toBe(true);
    expect(roots[1]!.hasAttribute("inert")).toBe(false);
    expect(document.activeElement?.id).toBe("nested-first");
    key("Escape");
    await flushPromises();
    expect(document.querySelectorAll("[role=dialog]")).toHaveLength(1);
    expect(document.activeElement?.id).toBe("child-trigger");
    expect(app.hasAttribute("inert")).toBe(true);
    key("Escape");
    await flushPromises();
    expect(document.querySelector("[role=dialog]")).toBeNull();
    expect(app.hasAttribute("inert")).toBe(false);
  });
  it("blocks Esc, backdrop and close buttons while pending then releases all state on unmount", async () => {
    const state = ref(true),
      open = ref(true);
    const wrapper = render(
      defineComponent({
        components: { UiDialog },
        setup: () => ({ state, open }),
        template:
          '<UiDialog v-model:open="open" title="处理中" :pending="state"><input autofocus/></UiDialog>',
      }),
    );
    await flushPromises();
    expect(
      document.querySelector("[role=dialog]")?.getAttribute("aria-busy"),
    ).toBe("true");
    key("Escape");
    document.querySelector<HTMLElement>(".theme-dialog-backdrop")!.click();
    document
      .querySelector<HTMLButtonElement>('[aria-label="关闭对话框"]')!
      .click();
    await flushPromises();
    expect(open.value).toBe(true);
    state.value = false;
    await nextTick();
    document.querySelector<HTMLElement>(".theme-dialog-backdrop")!.click();
    await flushPromises();
    expect(open.value).toBe(false);
    open.value = true;
    await flushPromises();
    wrapper.unmount();
    wrappers.splice(wrappers.indexOf(wrapper), 1);
    await flushPromises();
    expect(useOverlay().layers.value).toHaveLength(0);
    expect(app.hasAttribute("inert")).toBe(false);
  });
});

describe("theme confirmation and notification host", () => {
  it("requires an explicit decision, escapes text, rejects a duplicate click and resolves cancel/accept accurately", async () => {
    render(OverlayHost);
    const pending = confirmAction({
      title: "删除工单附件",
      message: "<script>leak()</script>",
      detail: "文件 example.txt，删除后不可恢复",
      tone: "danger",
      confirmLabel: "删除附件",
    });
    await flushPromises();
    const dialog = document.querySelector<HTMLElement>("[role=alertdialog]")!;
    expect(dialog.textContent).toContain("<script>leak()</script>");
    expect(dialog.querySelector("script")).toBeNull();
    expect(document.activeElement?.hasAttribute("data-dialog-cancel")).toBe(
      true,
    );
    await expect(
      confirmAction({ title: "第二次点击", message: "不应排队执行" }),
    ).resolves.toBe(false);
    dialog.querySelector<HTMLButtonElement>("[data-dialog-cancel]")!.click();
    await expect(pending).resolves.toBe(false);
    await flushPromises();
    const accepted = confirmAction({
      title: "关闭工单",
      message: "工单 #123",
      confirmLabel: "确认关闭",
    });
    await flushPromises();
    [
      ...document.querySelectorAll<HTMLButtonElement>(
        "[role=alertdialog] button",
      ),
    ]
      .find((button) => button.textContent === "确认关闭")!
      .click();
    await expect(accepted).resolves.toBe(true);
  });
  it("cancels an unresolved confirmation on navigation without submitting the abandoned action", async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: "/", component: { template: "<p>One</p>" } },
        { path: "/next", component: { template: "<p>Two</p>" } },
      ],
    });
    await router.push("/");
    render(OverlayHost, { global: { plugins: [router] } });
    const pending = confirmAction({
      title: "旧页面操作",
      message: "切换页面不得继续提交",
    });
    await flushPromises();
    await router.push("/next");
    await expect(pending).resolves.toBe(false);
    await flushPromises();
    expect(document.querySelector("[role=alertdialog]")).toBeNull();
  });
  it("shows notifications outside the inert page, deduplicates repeated feedback and cleans timers", async () => {
    vi.useFakeTimers();
    render(OverlayHost);
    const pending = confirmAction({ title: "确认", message: "内容" });
    await flushPromises();
    const baseline = vi.getTimerCount();
    toast.success("保存成功");
    toast.success("保存成功");
    toast.error("提交失败");
    await nextTick();
    expect(document.querySelectorAll(".theme-toast")).toHaveLength(2);
    expect(
      document.querySelector("[data-ui-toast-root]")?.hasAttribute("inert"),
    ).toBe(false);
    expect(
      document.querySelector(".theme-toast--error")?.getAttribute("role"),
    ).toBe("alert");
    await vi.advanceTimersByTimeAsync(4500);
    expect(document.querySelectorAll(".theme-toast")).toHaveLength(1);
    clearNotifications();
    await nextTick();
    expect(document.querySelectorAll(".theme-toast")).toHaveLength(0);
    await vi.advanceTimersByTimeAsync(0);
    expect(vi.getTimerCount()).toBe(baseline);
    disposeOverlays();
    await expect(pending).resolves.toBe(false);
  });
});

describe("verification dialog keeps request and closing semantics", () => {
  it("locks closing during validation and emits exactly once after the real deferred request completes", async () => {
    let finish: (value: {
      status: number;
      data: Record<string, unknown>;
    }) => void = () => {};
    vi.mocked(request).mockImplementation(
      () =>
        new Promise((resolve) => {
          finish = resolve;
        }) as ReturnType<typeof request>,
    );
    const wrapper = render(VerificationDialog, {
      props: { account: "owner@example.test" },
    });
    await flushPromises();
    const input = document.querySelector<HTMLInputElement>(
      'input[autocomplete="one-time-code"]',
    )!;
    input.value = "123456";
    input.dispatchEvent(new Event("input", { bubbles: true }));
    document
      .querySelector("form")!
      .dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));
    await nextTick();
    key("Escape");
    document.querySelector<HTMLElement>(".theme-dialog-backdrop")!.click();
    await nextTick();
    expect(wrapper.emitted("close")).toBeUndefined();
    expect(
      document.querySelector("[role=dialog]")?.getAttribute("aria-busy"),
    ).toBe("true");
    finish({ status: 200, data: {} });
    await flushPromises();
    expect(wrapper.emitted("verified")).toHaveLength(1);
    expect(
      document.querySelector("[role=dialog]")?.getAttribute("aria-busy"),
    ).toBe("false");
  });
  it("shows a real send cooldown and cleans it when the dialog closes", async () => {
    vi.useFakeTimers();
    vi.mocked(request).mockResolvedValue({ status: 200, data: {} });
    const wrapper = render(VerificationDialog, {
      props: { account: "owner@example.test" },
    });
    await flushPromises();
    [...document.querySelectorAll<HTMLButtonElement>("button")]
      .find((button) => button.textContent === "发送验证码")!
      .click();
    await flushPromises();
    expect(document.body.textContent).toContain("60s后重新获取");
    await vi.advanceTimersByTimeAsync(1000);
    expect(document.body.textContent).toContain("59s后重新获取");
    wrapper.unmount();
    wrappers.splice(wrappers.indexOf(wrapper), 1);
    clearNotifications();
    expect(vi.getTimerCount()).toBe(0);
  });
});
