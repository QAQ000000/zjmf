import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia } from "pinia";
import { mount, flushPromises } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import DashboardPage from "@/pages/DashboardPage.vue";
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: vi.fn(),
}));
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
function fixture() {
  return {
    account: {
      id: 7,
      username: "测试客户",
      created_at: 1700000000,
      masked_account: "138****0000",
      group_name: "标准客户",
      avatar: "/themes/clientarea/QRuser/assets/images/avatar.svg",
    },
    security: {
      verified: true,
      email_bound: true,
      phone_bound: false,
      password_set: true,
    },
    groups: [{ id: 71, name: "云服务器", count: 2 }],
    resources: Array.from({ length: 8 }, (_, index) => ({
      id: 101 + index,
      product_name: `云主机${index + 1}`,
      domain: `vm-${index + 1}`,
      domainstatus: "Active",
      dedicatedip: `192.0.2.${index + 1}`,
      nextduedate: 1800000000 + index * 86400,
      amount: "24.00",
      billingcycle: "monthly",
    })),
    activity: { created7: 2, created30: 4, payments30: "480.00" },
    finance: { monthly_total: "240.00" },
    hosts: [{ status: "Active", total: 8 }],
    tickets: 3,
    unpaid: { total: 2, amount: "300.00" },
    balance: "100.00",
    currency: { prefix: "¥", suffix: "" },
  };
}
type Data = ReturnType<typeof fixture>;
async function render(
  data: Partial<Data> | Record<string, unknown>,
  permissions?: string[],
) {
  const pinia = createPinia(),
    auth = useAuthStore(pinia);
  auth.token = "fixture-bearer";
  auth.bootstrap = {
    site: { name: "样板站", logo: "", terms_url: "/terms" },
    auth: {
      authenticated: true,
      contact_id: permissions ? 41 : 0,
      permissions: permissions || [],
    },
    user: { id: 7, username: "测试客户", credit: "987654321" },
    currency: { id: 1, prefix: "¥", suffix: "" },
    navigation: [],
    unread: { total: 0, types: [] },
    features: { recharge: true },
    locale: "chinese",
  };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: "/:pathMatch(.*)*", component: DashboardPage }],
  });
  await router.push("/dashboard");
  mocked.mockImplementation(async (path) => ({
    status: 200,
    data:
      path === "/dashboard"
        ? data
        : { list: [{ id: 18, title: "维护通知", push_time: 1700000000 }] },
  }));
  wrapper = mount(DashboardPage, { global: { plugins: [pinia, router] } });
  await flushPromises();
  return wrapper;
}
beforeEach(() => {
  sessionStorage.clear();
  mocked.mockReset();
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
});
describe("QRuser dashboard composition and permission projections", () => {
  it("restores one account strip and the legacy left/right content sections instead of four generic summary cards", async () => {
    const page = await render(fixture());
    expect(page.find(".dashboard-stats").exists()).toBe(false);
    expect(page.findAll('[data-dashboard-region="account"]')).toHaveLength(1);
    expect(page.get('[data-dashboard-region="account"]').text()).toContain(
      "标准客户",
    );
    expect(page.get('[data-dashboard-region="account"]').text()).toContain(
      "138****0000",
    );
    expect(
      page.get('.dashboard-main [data-dashboard-region="security"]').text(),
    ).toContain("安全中心");
    expect(
      page.get('.dashboard-main [data-dashboard-region="groups"]').text(),
    ).toContain("已开通产品");
    expect(
      page
        .get('.dashboard-main [data-dashboard-region="resources"]')
        .find("table")
        .exists(),
    ).toBe(true);
    expect(
      page.get('.dashboard-side [data-dashboard-region="activity"]').text(),
    ).toContain("7天内新增业务");
    expect(
      page.get('.dashboard-side [data-dashboard-region="finance"]').text(),
    ).toContain("本月入账");
    expect(
      page
        .get('.dashboard-side [data-dashboard-region="news"]')
        .find(".dashboard-timeline")
        .exists(),
    ).toBe(true);
    expect(page.text()).not.toContain("将到期");
    expect(page.get('a[href="/services?cate_id=71"]').text()).toContain(
      "云服务器",
    );
    expect(page.find('a[href="/services?groupid=71"]').exists()).toBe(false);
  });
  it("sorts only the supplied resource rows, keeps real host IDs and expands the local six-row preview", async () => {
    const page = await render(fixture());
    expect(
      page
        .findAll("[data-resource-id]")
        .map((row) => row.attributes("data-resource-id")),
    ).toEqual(["101", "102", "103", "104", "105", "106"]);
    await page.get('[aria-label="按到期时间降序"]').trigger("click");
    expect(
      page
        .findAll("[data-resource-id]")
        .map((row) => row.attributes("data-resource-id")),
    ).toEqual(["108", "107", "106", "105", "104", "103"]);
    await page.get('[aria-label="资源显示数量"]').setValue("10");
    expect(page.findAll("[data-resource-id]")).toHaveLength(8);
    expect(page.get('[data-resource-id="108"] a').attributes("href")).toBe(
      "/services/108",
    );
    expect(
      mocked.mock.calls.filter((call) => call[0] === "/dashboard"),
    ).toHaveLength(1);
  });
  it("computes the balance gauge from balance and unpaid amount, including a defined zero balance ratio", async () => {
    const page = await render(fixture());
    expect(
      page.get("[data-balance-ratio]").attributes("data-balance-ratio"),
    ).toBe("0.25");
    const dash = page
      .get(".balance-value")
      .attributes("stroke-dasharray")!
      .split(" ")
      .map(Number);
    expect(dash[0]! / dash[1]!).toBeCloseTo(0.25);
    page.unmount();
    wrapper = undefined;
    const empty = await render({
      ...fixture(),
      balance: "0.00",
      unpaid: { total: 0, amount: "0.00" },
    });
    expect(
      empty.get("[data-balance-ratio]").attributes("data-balance-ratio"),
    ).toBe("0");
    expect(empty.html()).not.toContain("NaN");
  });
  it("uses the current-month unpaid projection for the legacy gauge while retaining the all-time summary", async () => {
    const page = await render({
      ...fixture(),
      unpaid: { total: 2, amount: "300.00", month_amount: "100.00" },
    });
    expect(
      page.get("[data-balance-ratio]").attributes("data-balance-ratio"),
    ).toBe("0.5");
    expect(page.get('[data-dashboard-region="finance"]').text()).toContain(
      "未支付：¥100.00",
    );
    expect(page.get('[data-dashboard-region="account"]').text()).toContain(
      "未支付账单2",
    );
  });
  it("never exposes finance, security or resources to contacts lacking those permissions even if the response contains them", async () => {
    const page = await render(fixture(), ["orders"]);
    for (const region of [
      "security",
      "groups",
      "resources",
      "activity",
      "finance",
    ])
      expect(page.find(`[data-dashboard-region="${region}"]`).exists()).toBe(
        false,
      );
    expect(page.find(".dashboard-funds").exists()).toBe(false);
    expect(page.text()).not.toContain("192.0.2.");
    expect(page.text()).not.toContain("¥100.00");
    expect(page.text()).not.toContain("987654321");
    expect(page.text()).not.toContain("已认证");
    expect(page.get('[data-dashboard-region="news"]').text()).toContain(
      "维护通知",
    );
  });
  it("lets products-only contacts see resource and activity counts while withholding monetary activity", async () => {
    const page = await render(fixture(), ["products"]);
    expect(page.get('[data-dashboard-region="activity"]').text()).toContain(
      "30天内新增业务",
    );
    expect(page.get('[data-dashboard-region="resources"]').text()).toContain(
      "192.0.2.1",
    );
    expect(page.text()).not.toContain("30天内入账金额");
    expect(page.find('[data-dashboard-region="finance"]').exists()).toBe(false);
    expect(page.get(".dashboard-funds").text()).toBe("产品数量8");
  });
  it("shows unavailable data explicitly without fabricating zero balances or completed security states", async () => {
    const page = await render({
      hosts: null,
      tickets: null,
      unpaid: null,
      balance: null,
      security: null,
      groups: null,
      resources: null,
      activity: null,
      finance: null,
    });
    expect(page.get('[data-dashboard-region="security"]').text()).toContain(
      "安全状态暂未提供",
    );
    expect(page.get('[data-dashboard-region="resources"]').text()).toContain(
      "资源数据暂未提供",
    );
    expect(page.get('[data-dashboard-region="finance"]').text()).not.toContain(
      "0.00",
    );
    expect(page.find(".balance-value").exists()).toBe(false);
    expect(page.text()).not.toContain("已绑定");
    expect(page.text()).not.toContain("987654321");
  });
  it("offers the existing retry action after a dashboard failure and keeps public-news errors independent", async () => {
    const page = await render(fixture());
    // A new mount exercises the same initial failure state as a real navigation.
    page.unmount();
    wrapper = undefined;
    mocked.mockImplementation(async (path) => {
      if (path === "/dashboard") throw new Error("数据接口暂不可用");
      return { status: 200, data: { list: [] } };
    });
    const pinia = createPinia();
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: "/dashboard", component: DashboardPage }],
    });
    await router.push("/dashboard");
    wrapper = mount(DashboardPage, { global: { plugins: [pinia, router] } });
    await flushPromises();
    expect(wrapper.text()).toContain("数据接口暂不可用");
    mocked.mockImplementation(async (path) => ({
      status: 200,
      data: path === "/dashboard" ? fixture() : { list: [] },
    }));
    await wrapper.get("button").trigger("click");
    await flushPromises();
    expect(wrapper.text()).not.toContain("数据接口暂不可用");
    expect(wrapper.find('[data-dashboard-region="account"]').exists()).toBe(
      true,
    );
  });
});
