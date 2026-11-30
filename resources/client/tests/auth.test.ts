import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia } from "pinia";
import { flushPromises, mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { ApiError, request } from "@/api/http";
import LoginPage from "@/pages/auth/LoginPage.vue";
import RegisterPage from "@/pages/auth/RegisterPage.vue";
import ResetPasswordPage from "@/pages/auth/ResetPasswordPage.vue";
import CaptchaField from "@/components/CaptchaField.vue";

vi.mock("@/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/api/http")>();
  return { ...actual, request: vi.fn() };
});
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
const bootstrap = {
  site: { name: "测试站", logo: "" },
  auth: { authenticated: true, contact_id: 0, permissions: [] },
  user: { id: 7, username: "测试客户" },
  currency: null,
  navigation: [],
  unread: { total: 0, types: [] },
  features: {},
  locale: "chinese",
};
async function render(
  component: typeof LoginPage | typeof RegisterPage | typeof ResetPasswordPage,
  name = "login",
) {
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
      { path: "/dashboard", component: { template: "<p>dashboard</p>" } },
      { path: "/catalog", component: { template: "<p>catalog</p>" } },
    ],
  });
  await router.push({ name });
  wrapper = mount(component, {
    global: {
      plugins: [createPinia(), router],
      stubs: { AuthLayout: { template: "<main><slot /></main>" } },
    },
  });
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

describe("Unified SPA authentication", () => {
  it("submits nested email credentials and enters the same dashboard application", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        data: { login_email: { captcha: 0 } },
      })
      .mockResolvedValueOnce({
        status: 200,
        jwt: "test-session-token",
        data: {},
      })
      .mockResolvedValueOnce({ status: 200, data: bootstrap });
    const { page, router } = await render(LoginPage);
    await page.get("#login-account").setValue("user@example.test");
    await page.get("#login-password").setValue("secret123");
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(mocked).toHaveBeenNthCalledWith(2, "/login", {
      method: "POST",
      body: {
        email: {
          email: "user@example.test",
          password: "secret123",
          captcha: "",
          idtoken: "",
        },
      },
    });
    expect(mocked).toHaveBeenNthCalledWith(3, "/bootstrap");
    expect(router.currentRoute.value.path).toBe("/dashboard");
    expect(sessionStorage.getItem("zjmf.client.bearer")).toBe(
      "test-session-token",
    );
  });

  it("does not bypass a secondary verification challenge before repeating login", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        data: { login_email: { captcha: 0 } },
      })
      .mockRejectedValueOnce(
        new ApiError(400, {
          msg: {
            second_verify: [{ name: "email", account: "use****example.test" }],
          },
        }),
      )
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({
        status: 200,
        jwt: "after-verification",
        data: {},
      })
      .mockResolvedValueOnce({ status: 200, data: bootstrap });
    const { page, router } = await render(LoginPage);
    await page.get("#login-account").setValue("user@example.test");
    await page.get("#login-password").setValue("secret123");
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(router.currentRoute.value.name).toBe("login");
    expect(page.get("#second-account").element).toHaveProperty(
      "value",
      "user@example.test",
    );
    await page.get("#second-code").setValue("654321");
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(mocked).toHaveBeenNthCalledWith(3, "/second_verify", {
      method: "POST",
      body: { account: "user@example.test", code: "654321" },
    });
    expect(mocked.mock.calls[3]?.[0]).toBe("/login");
    expect(router.currentRoute.value.path).toBe("/dashboard");
  });

  it("preserves captcha input tokens while normalizing the legacy image MIME prefix", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: { img: "data:png;base64,iVBORw0KGgo=", idtoken: "captcha-one" },
    });
    wrapper = mount(CaptchaField);
    await flushPromises();
    expect(wrapper.get("img").attributes("src")).toBe(
      "data:image/png;base64,iVBORw0KGgo=",
    );
    expect(wrapper.emitted("token")).toEqual([[""], ["captcha-one"]]);
    await wrapper.get("input").setValue("ABCD");
    expect(wrapper.emitted("update:modelValue")).toEqual([["ABCD"]]);
  });

  it("refuses a captcha image using an active URL scheme", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: { img: "javascript:alert(1)", idtoken: "must-not-use" },
    });
    wrapper = mount(CaptchaField);
    await flushPromises();
    expect(wrapper.find("img").exists()).toBe(false);
    expect(wrapper.emitted("token")).toEqual([[""]]);
    expect(wrapper.text()).toContain("验证码图片格式无效");
  });

  it("retains required registration fields and sends no request for mismatching passwords", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: {
        register_email: { captcha: 0, code: 0 },
        system_fields: [{ name: "username", require: 1 }],
        custom_fields: [
          { id: 3, fieldname: "公司部门", fieldtype: "text", required: 1 },
        ],
      },
    });
    const { page } = await render(RegisterPage, "register");
    expect(page.get("#system-username").attributes("required")).toBeDefined();
    expect(page.get("#custom-3").attributes("required")).toBeDefined();
    await page.get("#register-account").setValue("user@example.test");
    await page.get("#register-password").setValue("secret123");
    await page.get("#register-confirm").setValue("different123");
    await page.get("form").trigger("submit");
    expect(mocked).toHaveBeenCalledTimes(1);
    expect(page.text()).toContain("两次输入的密码不一致");
  });

  it("sends the reset code and password to the proper nested email contract", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        data: { pwreset_email: { captcha: 0 } },
      })
      .mockResolvedValueOnce({ status: 200, data: {} });
    const { page } = await render(ResetPasswordPage, "password-reset");
    await page.get("#reset-account").setValue("user@example.test");
    await page.get("#reset-password").setValue("newsecret123");
    await page.get("#reset-confirm").setValue("newsecret123");
    await page.get("#reset-code").setValue("123456");
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(mocked).toHaveBeenNthCalledWith(2, "/pwreset", {
      method: "POST",
      body: {
        email: {
          email: "user@example.test",
          phone_code: "86",
          password: "newsecret123",
          code: "123456",
          captcha: "",
          idtoken: "",
        },
      },
    });
    expect(page.text()).toContain("密码重置成功");
    expect(page.find("#reset-password").exists()).toBe(false);
  });
});
