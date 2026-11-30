import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { flushPromises, mount } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { downloadFile, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import TicketCreatePage from "@/pages/support/TicketCreatePage.vue";
import TicketDetailPage from "@/pages/support/TicketDetailPage.vue";
import LogsPage from "@/pages/support/LogsPage.vue";
import ContactsPage from "@/pages/account/ContactsPage.vue";
import ProfilePage from "@/pages/account/ProfilePage.vue";
import ApiManagementPage from "@/pages/account/ApiManagementPage.vue";
import SecurityPage from "@/pages/account/SecurityPage.vue";

vi.mock("@/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/api/http")>();
  return { ...actual, request: vi.fn(), downloadFile: vi.fn() };
});
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
function authenticated(contact = 0) {
  const pinia = createPinia();
  setActivePinia(pinia);
  const auth = useAuthStore();
  auth.token = "test-token";
  auth.bootstrap = {
    site: { name: "测试站", logo: "" },
    auth: {
      authenticated: true,
      contact_id: contact,
      permissions: ["products", "tickets", "profile", "contacts"],
    },
    user: { id: 7, username: "测试客户" },
    currency: null,
    navigation: [],
    unread: { total: 0, types: [] },
    features: {},
    locale: "chinese",
  };
  return { pinia, auth };
}
async function router() {
  const value = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: "/:pathMatch(.*)*", component: { template: "<p>page</p>" } },
    ],
  });
  await value.push("/tickets/new");
  return value;
}
beforeEach(() => {
  sessionStorage.clear();
  mocked.mockReset();
  vi.mocked(downloadFile).mockReset();
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.restoreAllMocks();
});

describe("Account and support workflows", () => {
  it("creates a ticket with internal host ID and departmental custom fields, then navigates to its internal ID", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        data: {
          department: [
            {
              id: 2,
              name: "技术支持",
              custom_fields: [
                { id: 8, name: "机房", type: "text", required: 1 },
              ],
            },
          ],
          priority: ["high", "medium", "low"],
          host: [
            { id: 42, name: "server", product_name: "云主机", ip: "10.0.0.1" },
          ],
        },
      })
      .mockResolvedValueOnce({ status: 200, data: { id: 55, tid: "800055" } });
    const state = authenticated();
    const routing = await router();
    wrapper = mount(TicketCreatePage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    await wrapper.get("#ticket-host").setValue("42");
    await wrapper.get("#ticket-title").setValue("网络故障");
    await wrapper.get("#ticket-content").setValue("第一行\n第二行");
    await wrapper.get("#ticket-custom-8").setValue("北京");
    await wrapper.get("form").trigger("submit");
    await flushPromises();
    expect(mocked.mock.calls[1]).toEqual([
      "/tickets",
      {
        method: "POST",
        body: {
          department_id: 2,
          host_id: 42,
          priority: "medium",
          title: "网络故障",
          content: "第一行\n第二行",
          attachment: [],
          custom_fields: { 8: "北京" },
        },
      },
    ]);
    expect(routing.currentRoute.value.path).toBe("/tickets/55");
  });
  it("renders purified ticket content and downloads attachments with the authenticated helper", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: {
        ticket: {
          id: 55,
          tid: "800055",
          title: "测试",
          content:
            "<p>正常内容</p><img src=x onerror=alert(1)><script>alert(1)</script>",
          status: 1,
          status_label: "待回复",
          department_name: "技术",
          create_time: 1,
          attachments: [
            {
              name: "说明.txt",
              filename: "receipt^说明.txt",
              url: "/v1/client/tickets/55/attachments/receipt%5E%E8%AF%B4%E6%98%8E.txt",
            },
          ],
        },
        replies: [],
        evaluate: false,
      },
    });
    const state = authenticated();
    const routing = await router();
    await routing.push("/tickets/55");
    wrapper = mount(TicketDetailPage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    expect(wrapper.find("script").exists()).toBe(false);
    expect(wrapper.find("[onerror]").exists()).toBe(false);
    expect(wrapper.text()).toContain("正常内容");
    await wrapper.get('a[href*="/attachments/"]').trigger("click");
    await flushPromises();
    expect(downloadFile).toHaveBeenCalledWith(
      "/tickets/55/attachments/receipt%5E%E8%AF%B4%E6%98%8E.txt",
      "说明.txt",
    );
  });
  it("submits contact permission revocation explicitly without overwriting the omitted WeChat binding", async () => {
    const result = {
      status: 200,
      data: {
        contact_list: [
          { id: 4, username: "联系人", email: "contact@example.test" },
        ],
        contact_data: {
          id: 4,
          username: "联系人",
          email: "contact@example.test",
          wechat_id: 999,
          permissions_arr: ["products"],
          status: 1,
        },
        permissions: [{ name: "products", name_zh: "查看产品" }],
      },
    };
    mocked
      .mockResolvedValueOnce(result)
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce(result);
    const state = authenticated();
    const routing = await router();
    wrapper = mount(ContactsPage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    await wrapper.get('input[value="products"]').setValue(false);
    await wrapper.get("form").trigger("submit");
    await flushPromises();
    const options = mocked.mock.calls[1]?.[1];
    expect(options?.method).toBe("POST");
    expect(options?.body).toMatchObject({ cid: 4, permissions: [] });
    expect(options?.body).not.toHaveProperty("wechat_id");
  });
  it("makes zero API-key reads for a contact even if mounted directly outside the router guard", async () => {
    const state = authenticated(8);
    const routing = await router();
    wrapper = mount(ApiManagementPage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    expect(mocked).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain("子账号无权读取或修改");
  });
  it("keeps empty-string profile fields and excludes sensitive API keys from updates", async () => {
    mocked
      .mockResolvedValueOnce({
        status: 200,
        data: {
          user: {
            username: "客户",
            companyname: "旧公司",
            email: "user@example.test",
            currency: 1,
            defaultgateway: "alipay",
            marketing_emails_opt_in: 0,
            api_password: "MUST-NOT-FORWARD",
          },
          customs: [
            { id: 2, fieldname: "部门", fieldtype: "text", value: "研发" },
          ],
          gateways: [{ name: "alipay", title: "支付宝" }],
        },
      })
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({
        status: 200,
        data: { user: { username: "客户" }, customs: [], gateways: [] },
      })
      .mockResolvedValueOnce({
        status: 200,
        data: {
          site: { name: "test", logo: "" },
          auth: { authenticated: true, contact_id: 0, permissions: [] },
          user: { id: 7, username: "客户" },
          currency: null,
          navigation: [],
          unread: { total: 0, types: [] },
          features: {},
          locale: "chinese",
        },
      });
    const state = authenticated();
    const routing = await router();
    wrapper = mount(ProfilePage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    await wrapper.get("#profile-companyname").setValue("");
    await wrapper.get("form").trigger("submit");
    await flushPromises();
    expect(mocked.mock.calls[1]?.[1]?.body).toMatchObject({
      companyname: "",
      custom: { 2: "研发" },
    });
    expect(mocked.mock.calls[1]?.[1]?.body).not.toHaveProperty("api_password");
  });
  it("renders log descriptions as text without mounting attacker HTML", async () => {
    mocked.mockResolvedValueOnce({
      status: 200,
      data: {
        log: [
          {
            id: 1,
            description:
              '正常 <a href="javascript:alert(1)">User ID:7</a><img src=x onerror=alert(1)>',
            ip: "127.0.0.1",
            user: "客户",
            create_time: 1,
          },
        ],
        total: 1,
      },
    });
    const state = authenticated();
    const routing = await router();
    wrapper = mount(LogsPage, { global: { plugins: [state.pinia, routing] } });
    await flushPromises();
    expect(wrapper.find("img").exists()).toBe(false);
    expect(wrapper.find('a[href^="javascript"]').exists()).toBe(false);
    expect(wrapper.text()).toContain("正常 User ID:7");
  });
  it("does not expose primary password controls to a contact", async () => {
    const security = {
      email: "user@example.test",
      phone: "",
      phone_code: "86",
      has_password: true,
      can_change_password: false,
      second_verify: false,
      allow_second_verify: false,
      email_remind: false,
      sms_remind: false,
      password_captcha: false,
    };
    mocked.mockResolvedValueOnce({ status: 200, data: security });
    const state = authenticated(8);
    const routing = await router();
    wrapper = mount(SecurityPage, {
      global: { plugins: [state.pinia, routing] },
    });
    await flushPromises();
    expect(wrapper.find("#security-new-password").exists()).toBe(false);
    expect(mocked).toHaveBeenCalledTimes(1);
  });
});
