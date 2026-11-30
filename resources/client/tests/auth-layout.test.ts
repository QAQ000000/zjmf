import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia } from "pinia";
import { flushPromises, mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { ApiError, request } from "@/api/http";
import type { AuthOptions } from "@/composables/useAuthOptions";
import { useAuthStore } from "@/stores/auth";
import LoginPage from "@/pages/auth/LoginPage.vue";
import RegisterPage from "@/pages/auth/RegisterPage.vue";
import ResetPasswordPage from "@/pages/auth/ResetPasswordPage.vue";
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: vi.fn(),
}));
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
const bootstrap = {
  site: { name: "样板站", logo: "" },
  auth: { authenticated: true, contact_id: 0, permissions: [] },
  user: { id: 7, username: "测试客户" },
  currency: null,
  navigation: [],
  unread: { total: 0, types: [] },
  features: {},
  locale: "chinese",
};
async function render(
  name: "login" | "register" | "reset",
  options: AuthOptions,
) {
  const pinia = createPinia();
  useAuthStore(pinia).bootstrap = bootstrap;
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: "/login", name: "login", component: LoginPage },
      { path: "/register", name: "register", component: RegisterPage },
      {
        path: "/password/reset",
        name: "password-reset",
        component: ResetPasswordPage,
      },
      { path: "/catalog", component: { template: "<p>商城</p>" } },
      { path: "/dashboard", component: { template: "<p>用户中心</p>" } },
    ],
  });
  await router.push({
    name: name === "reset" ? "password-reset" : name,
    query: { redirect: "/client/cart" },
  });
  mocked.mockResolvedValueOnce({ status: 200, data: options });
  wrapper = mount(
    { login: LoginPage, register: RegisterPage, reset: ResetPasswordPage }[
      name
    ],
    { global: { plugins: [pinia, router] } },
  );
  await flushPromises();
  return { page: wrapper, router };
}
beforeEach(() => {
  sessionStorage.clear();
  mocked.mockReset();
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.useRealTimers();
});
describe("QRuser authentication layout composition", () => {
  it("keeps login illustration, outer tabs and inner form in their legacy regions without a new marketing heading", async () => {
    const { page } = await render("login", {
      login_phone: {},
      login_email: {},
      login_phone_captcha: {},
    });
    expect(
      page.get('[data-auth-page="login"]').attributes("data-auth-layout"),
    ).toBe("split");
    const illustration = page.get('[data-legacy-region="loginAdv"]');
    expect(illustration.get("img").attributes("src")).toBe(
      "/themes/clientarea/QRuser/assets/images/loginleft.png",
    );
    expect(
      page
        .get('[data-legacy-region="QRLoginSwitchDiv"]')
        .findAll('[role="tab"]'),
    ).toHaveLength(2);
    expect(
      page
        .get('[data-legacy-region="hwLoginDivId"]')
        .find('[role="tablist"]')
        .exists(),
    ).toBe(false);
    expect(
      page.get('[data-legacy-region="hwLoginDivId"]').find("form").exists(),
    ).toBe(true);
    expect(page.get("#auth-title").classes()).toContain("sr-only");
    expect(page.get('label[for="login-password"]').classes()).toContain(
      "sr-only",
    );
    expect(page.text()).not.toContain("便捷、安全的云端服务");
    expect(page.text()).not.toContain("统一用户中心");
    expect(page.get('a[href="/register?redirect=/client/cart"]').text()).toBe(
      "立即注册",
    );
  });
  for (const [name, title, field, body] of [
    ["register", "样板站账号注册", "#register-account", "qrebg"],
    ["reset", "样板站找回密码", "#reset-account", "qregb"],
  ] as const)
    it(`${name} has its own single-column title strip and form rather than the login illustration`, async () => {
      const options =
        name === "register"
          ? { register_email: { code: 0 } }
          : { pwreset_email: {} };
      const { page } = await render(name, options);
      expect(
        page.get(`[data-auth-page="${name}"]`).attributes("data-auth-layout"),
      ).toBe("single");
      expect(page.find('[data-legacy-region="loginAdv"]').exists()).toBe(false);
      expect(page.get('[data-legacy-region="item"] h1').text()).toBe(title);
      expect(
        page.get(`[data-legacy-region="${body}"]`).find(field).exists(),
      ).toBe(true);
      expect(page.get(field).attributes("required")).toBeDefined();
      expect(page.find(".auth-heading p").exists()).toBe(false);
    });
  it("keeps SMS login as the phone tab's secondary method and sends the mature phone_code payload", async () => {
    const { page } = await render("login", {
      login_phone: {},
      login_email: {},
      login_phone_captcha: {},
    });
    const tab = page
      .findAll('[role="tab"]')
      .find((item) => item.text() === "手机登录")!;
    await page.get('[data-auth-action="toggle-phone-method"]').trigger("click");
    expect(tab.attributes("aria-selected")).toBe("true");
    expect(page.find("#login-password").exists()).toBe(false);
    await page.get("#login-phone").setValue("13800000000");
    await page.get("#login-code").setValue("123456");
    mocked.mockRejectedValueOnce(
      new ApiError(400, { msg: "测试验证码已失效" }),
    );
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(mocked.mock.calls[1]).toEqual([
      "/login",
      {
        method: "POST",
        body: {
          phone_code: {
            phone: "13800000000",
            phone_code: "86",
            code: "123456",
            password: "",
            captcha: "",
            idtoken: "",
          },
        },
      },
    ]);
    expect(page.text()).toContain("测试验证码已失效");
    await page.get('[data-auth-action="toggle-phone-method"]').trigger("click");
    expect(page.find("#login-password").exists()).toBe(true);
  });
  it("continues to expose SMS when password phone login is disabled", async () => {
    const { page } = await render("login", { login_phone_captcha: {} });
    expect(page.findAll('[role="tab"]')).toHaveLength(1);
    expect(page.find("#login-code").exists()).toBe(true);
    expect(page.find("#login-password").exists()).toBe(false);
    expect(page.find('[data-auth-action="toggle-phone-method"]').exists()).toBe(
      false,
    );
  });
  for (const [name, method] of [
    ["login", "login_phone"],
    ["register", "register_phone"],
    ["reset", "pwreset_phone"],
  ] as const)
    it(`${name} selects the default country when the real API prefixes phone codes with +`, async () => {
      const { page } = await render(name, {
        [method]: {},
        sms_country: [
          { phone_code: "+86", link: "中国 +86" },
          { phone_code: "+852", link: "中国香港 +852" },
        ],
      });
      const select = page.get<HTMLSelectElement>('[aria-label="手机区号"]');
      expect(select.element.value).toBe("86");
      expect(select.element.selectedOptions[0]?.textContent).toContain(
        "中国 +86",
      );
      await select.setValue("852");
      expect(select.element.value).toBe("852");
      expect(select.element.selectedOptions[0]?.textContent).toContain(
        "中国香港 +852",
      );
    });
  it("keeps the secondary verification flow inside the form pane and removes the primary tabs while challenged", async () => {
    const { page } = await render("login", { login_email: {} });
    await page.get("#login-account").setValue("owner@example.test");
    await page.get("#login-password").setValue("secret123");
    mocked.mockRejectedValueOnce(
      new ApiError(400, {
        msg: {
          second_verify: [{ name: "email", account: "own****example.test" }],
        },
      }),
    );
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(page.find('[data-legacy-region="QRLoginSwitchDiv"]').exists()).toBe(
      false,
    );
    expect(
      page
        .get('[data-legacy-region="hwLoginDivId"]')
        .find("#second-code")
        .exists(),
    ).toBe(true);
    expect(page.get("#second-account").element).toHaveProperty(
      "value",
      "owner@example.test",
    );
    expect(mocked).toHaveBeenCalledTimes(2);
  });
});
