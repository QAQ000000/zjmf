import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { flushPromises, mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { ApiError, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { pendingOauthLink, setPendingOauthLink } from "@/utils/oauth";
import OauthCallbackPage from "@/pages/auth/OauthCallbackPage.vue";
import OauthBindingsPanel from "@/components/OauthBindingsPanel.vue";
import ResourceApiPanel from "@/components/ResourceApiPanel.vue";
vi.mock("@/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/api/http")>();
  return { ...actual, request: vi.fn() };
});
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
const bootstrap = {
  site: { name: "Site", logo: "" },
  auth: { authenticated: true, contact_id: 0, permissions: [] },
  user: { id: 7, username: "Owner" },
  currency: null,
  navigation: [],
  unread: { total: 0, types: [] },
  features: {},
  locale: "chinese",
};
async function setup(path = "/auth/callback?grant=one-time-grant") {
  const pinia = createPinia();
  setActivePinia(pinia);
  const auth = useAuthStore();
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: "/auth/callback", component: OauthCallbackPage },
      {
        path: "/login",
        name: "login",
        component: { template: "<p>login</p>" },
      },
      {
        path: "/register",
        name: "register",
        component: { template: "<p>register</p>" },
      },
      { path: "/dashboard", component: { template: "<p>dashboard</p>" } },
      { path: "/security", component: { template: "<p>security</p>" } },
      { path: "/catalog", component: { template: "<p>catalog</p>" } },
    ],
  });
  await router.push(path);
  return { pinia, auth, router };
}
beforeEach(() => {
  sessionStorage.clear();
  setPendingOauthLink(null);
  mocked.mockReset();
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  setPendingOauthLink(null);
  vi.restoreAllMocks();
});
describe("OAuth and resource API contracts", () => {
  it("exchanges an opaque callback grant for a Bearer without putting the JWT in a redirect URL", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        jwt: "exchanged-jwt-only-in-memory",
        data: {},
      })
      .mockResolvedValueOnce({ status: 200, data: bootstrap });
    const state = await setup();
    wrapper = mount(OauthCallbackPage, {
      global: {
        plugins: [state.pinia, state.router],
        stubs: { AuthLayout: { template: "<main><slot/></main>" } },
      },
    });
    await flushPromises();
    expect(mocked.mock.calls[0]).toEqual([
      "/oauth/exchange",
      { method: "POST", body: { grant: "one-time-grant" } },
    ]);
    expect(state.auth.token).toBe("exchanged-jwt-only-in-memory");
    expect(state.router.currentRoute.value.path).toBe("/dashboard");
    expect(window.location.href).not.toContain("exchanged-jwt");
  });
  it("stores an unlinked provider ticket and requires an explicit authenticated confirmation", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: {
        requires_binding: true,
        link_ticket: "pending-link",
        provider: "测试 OAuth",
      },
    });
    const state = await setup();
    wrapper = mount(OauthCallbackPage, {
      global: {
        plugins: [state.pinia, state.router],
        stubs: { AuthLayout: { template: "<main><slot/></main>" } },
      },
    });
    await flushPromises();
    expect(pendingOauthLink.value).toEqual({
      ticket: "pending-link",
      provider: "测试 OAuth",
    });
    expect(mocked).toHaveBeenCalledTimes(1);
    expect(wrapper.text()).toContain("先登录或注册");
    wrapper.unmount();
    state.auth.token = "bearer";
    state.auth.bootstrap = bootstrap;
    mocked
      .mockResolvedValueOnce({ status: 200, data: [] })
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({ status: 200, data: [] });
    wrapper = mount(OauthBindingsPanel, {
      global: { plugins: [state.pinia, state.router] },
    });
    await flushPromises();
    expect(
      mocked.mock.calls.filter((call) => call[0] === "/oauth/link"),
    ).toHaveLength(0);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "确认关联")!
      .trigger("click");
    await flushPromises();
    expect(mocked).toHaveBeenCalledWith("/oauth/link", {
      method: "POST",
      body: { ticket: "pending-link" },
    });
    expect(pendingOauthLink.value).toBeNull();
  });
  it("keeps an OAuth login challenge unauthenticated until verification succeeds", async () => {
    mocked.mockRejectedValueOnce(
      new ApiError(409, {
        data: {
          requires_verification: true,
          channels: [{ name: "email", account: "own****@example.test" }],
        },
      }),
    );
    const state = await setup();
    wrapper = mount(OauthCallbackPage, {
      global: {
        plugins: [state.pinia, state.router],
        stubs: { AuthLayout: { template: "<main><slot/></main>" } },
      },
    });
    await flushPromises();
    expect(state.auth.token).toBe("");
    expect(wrapper.find("#oauth-verification-account").exists()).toBe(true);
    expect(mocked).toHaveBeenCalledTimes(1);
    expect(state.router.currentRoute.value.path).toBe("/auth/callback");
  });
  it("shows a disabled resource API without fetching a secret or exposing reset controls", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: {
        available: false,
        eligible: false,
        requirements: { phone: false, realname: false },
        client: { api_open: 0 },
        dates: [],
        form_api: [],
        free_products: [],
      },
    });
    wrapper = mount(ResourceApiPanel);
    await flushPromises();
    expect(wrapper.text()).toContain("暂未开放资源 API");
    expect(mocked).toHaveBeenCalledTimes(1);
    expect(wrapper.find('input[type="password"]').exists()).toBe(false);
  });
});
