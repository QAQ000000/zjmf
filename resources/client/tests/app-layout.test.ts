import { mount, flushPromises } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { describe, expect, it, vi } from "vitest";
import AppLayout from "@/layouts/AppLayout.vue";
const state = vi.hoisted(() => ({
  auth: {
    isAuthenticated: true,
    token: "fixture",
    user: { username: "演示客户", avatar: "" },
    bootstrap: {
      site: { name: "站点", logo: "" },
      navigation: [],
      unread: { total: 2 },
      auth: { contact_id: 0 },
    },
    can: (permission: string) => permission !== "profile",
    logout: vi.fn(),
  },
  cart: { count: 1, load: vi.fn(), clear: vi.fn() },
}));
vi.mock("@/stores/auth", () => ({ useAuthStore: () => state.auth }));
vi.mock("@/stores/cart", () => ({ useCartStore: () => state.cart }));
function width(value: number) {
  Object.defineProperty(window, "innerWidth", { configurable: true, value });
  window.dispatchEvent(new Event("resize"));
}
async function render() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: "/:pathMatch(.*)*", component: { template: "<div />" } }],
  });
  await router.push("/dashboard");
  await router.isReady();
  const wrapper = mount(AppLayout, {
    attachTo: document.body,
    global: { plugins: [router] },
  });
  await flushPromises();
  return { wrapper, router };
}
describe("legacy navigation shell", () => {
  it("collapses desktop navigation and scopes the account dropdown by permission", async () => {
    width(1440);
    const { wrapper } = await render();
    expect(wrapper.find(".client-sidebar").exists()).toBe(true);
    await wrapper.get('button[aria-label="收起导航菜单"]').trigger("click");
    expect(wrapper.get(".client-layout").classes()).toContain("is-collapsed");
    await wrapper.get(".client-user").trigger("click");
    expect(wrapper.get("#client-account-dropdown").text()).toContain(
      "我的账单",
    );
    expect(wrapper.get("#client-account-dropdown").text()).not.toContain(
      "个人资料",
    );
    (wrapper.get("#client-account-dropdown a").element as HTMLElement).focus();
    await wrapper
      .get("#client-account-dropdown a")
      .trigger("keydown", { key: "Escape" });
    expect(wrapper.find("#client-account-dropdown").exists()).toBe(false);
    expect(document.activeElement).toBe(wrapper.get(".client-user").element);
    wrapper.unmount();
  });
  it("uses the shared drawer below the old 992px breakpoint and closes on navigation", async () => {
    width(992);
    const { wrapper, router } = await render();
    expect(wrapper.find(".client-sidebar").exists()).toBe(false);
    await wrapper.get('button[aria-label="打开导航菜单"]').trigger("click");
    await flushPromises();
    expect(document.querySelector(".theme-dialog--drawer")).not.toBeNull();
    expect(document.body.style.overflow).toBe("hidden");
    await router.push("/billing");
    await flushPromises();
    expect(document.querySelector(".theme-dialog--drawer")).toBeNull();
    expect(document.body.style.overflow).not.toBe("hidden");
    width(1440);
    await flushPromises();
    expect(wrapper.find(".client-sidebar").exists()).toBe(true);
    wrapper.unmount();
  });
});
