import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, afterEach, describe, expect, it, vi } from "vitest";
import { createRouter, createMemoryHistory } from "vue-router";
import CatalogPage from "../src/pages/commerce/CatalogPage.vue";
import ConfigurationPage from "../src/pages/commerce/ConfigurationPage.vue";
import {
  generatePassword,
  passwordError,
  quantityError,
  regionChoices,
} from "../src/modules/commerce/presentation";
import type { ConfigOption, PasswordRules } from "../src/api/commerce";
const api = vi.hoisted(() => ({
  catalogue: vi.fn(),
  configuration: vi.fn(),
  quote: vi.fn(),
  add: vi.fn(),
  editPage: vi.fn(),
  edit: vi.fn(),
}));
vi.mock("../src/api/commerce", () => ({ commerce: api }));
const product = (id: number, name: string) => ({
  id,
  name,
  description: "<ul><li>2 核 CPU</li></ul>",
  price: "15",
  original_price: "20",
  trial: { price: "2", duration: 3, unit: "day" },
  billingcycle: "annually",
  billingcycle_label: "年",
  stock_control: true,
  stock: 20,
});
const currency = { id: 1, prefix: "￥", suffix: "" };
const option = {
  id: 4,
  option_name: "磁盘",
  option_type: 4,
  qty_minimum: 2,
  qty_maximum: 10,
  qty_stage: 2,
  unit: "GB",
  sub: [
    { id: 40, qty_minimum: 2, qty_maximum: 4 },
    { id: 41, qty_minimum: 8, qty_maximum: 10 },
  ],
} as ConfigOption;
const policy: PasswordRules = {
  length: 12,
  upper: true,
  lower: true,
  number: true,
  special: true,
};
async function render(
  component: typeof CatalogPage | typeof ConfigurationPage,
  path: string,
) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: "/catalog", component: CatalogPage },
      { path: "/catalog/:id/configure", component: ConfigurationPage },
      { path: "/cart", component: { template: "<div>Cart</div>" } },
    ],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(component, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}
beforeEach(() => {
  vi.clearAllMocks();
  api.catalogue.mockResolvedValue({
    data: {
      currency,
      checkout_currency: currency,
      categories: [
        {
          id: 1,
          name: "云服务",
          groups: [
            {
              id: 11,
              name: "香港",
              headline: "香港云",
              tagline: "低延迟线路",
              products: [product(1, "香港一号")],
            },
            {
              id: 12,
              name: "东京",
              headline: "东京云",
              tagline: "亚洲线路",
              products: [product(2, "东京一号")],
            },
          ],
        },
        {
          id: 2,
          name: "托管",
          groups: [
            { id: 21, name: "机柜", products: [product(3, "独立机柜")] },
          ],
        },
      ],
    },
  });
  api.configuration.mockResolvedValue({
    data: {
      product: {
        id: 1,
        name: "云主机",
        description: "",
        allow_quantity: true,
        stock_control: true,
        stock: 20,
        hostname: { show: true, value: "host-fixed" },
        password: { show: true, value: "Aa123456789@", rules: policy },
      },
      currency,
      billingcycle: "monthly",
      cycles: [
        {
          billingcycle: "monthly",
          billingcycle_zh: "月付",
          price: "10",
          setup_fee: "2",
          cycle_discount: 9,
        },
      ],
      options: [
        {
          id: 6,
          option_name: "内存",
          option_type: 6,
          sub: [
            { id: 61, option_name: "4 GB" },
            { id: 62, option_name: "8 GB" },
          ],
        },
        {
          id: 5,
          option_name: "系统",
          option_type: 5,
          sub: {
            ubuntu: {
              option_name: "Ubuntu",
              child: [
                { id: 51, version: "22.04" },
                { id: 52, version: "24.04" },
              ],
            },
            debian: {
              option_name: "Debian",
              child: [{ id: 53, version: "12" }],
            },
          },
        },
        option,
      ],
      rules: [],
      custom_fields: [],
      capabilities: {
        configuration: true,
        v10_module: false,
        module_notice: "",
      },
    },
  });
  api.quote.mockResolvedValue({
    data: {
      currency,
      quantity: 1,
      billingcycle: "monthly",
      total: "25",
      sale_total: "20",
      setup_fee: "2",
      details: {
        product_price: "10",
        product_setup_fee: "2",
        child: [
          {
            option_name: "内存",
            suboption_name: "4 GB",
            suboption_price: "10",
            suboption_setup_fee: "3",
          },
        ],
      },
    },
  });
  api.add.mockResolvedValue({ status: 200 });
});
afterEach(() => vi.useRealTimers());
describe("QRccart catalogue restoration", () => {
  it("defaults to the first subgroup and restores a bookmarked category/group with its introduction", async () => {
    const { wrapper, router } = await render(
      CatalogPage,
      "/catalog?site=sample",
    );
    expect(wrapper.text()).toContain("香港一号");
    expect(wrapper.text()).not.toContain("东京一号");
    expect(wrapper.text()).toContain("低延迟线路");
    await wrapper
      .findAll(".product-navigation-options button")
      .find((button) => button.text() === "东京")!
      .trigger("click");
    await flushPromises();
    expect(router.currentRoute.value.query).toMatchObject({
      fid: "1",
      gid: "12",
      site: "sample",
    });
    expect(wrapper.text()).toContain("东京一号");
    expect(wrapper.text()).toContain("亚洲线路");
    wrapper.unmount();
    const next = await render(CatalogPage, "/catalog?fid=1&gid=12");
    expect(next.wrapper.text()).toContain("东京一号");
    expect(next.wrapper.text()).not.toContain("香港一号");
    next.wrapper.unmount();
  });
  it("shows customer savings, original and trial prices with the actual billing cycle", async () => {
    const { wrapper } = await render(CatalogPage, "/catalog");
    expect(wrapper.text()).toContain("25%折扣");
    expect(wrapper.text()).toContain("原价：￥20.00");
    expect(wrapper.text()).toContain("立省：￥5.00");
    expect(wrapper.text()).toContain("3 天");
    expect(wrapper.find(".product-current").text()).toContain("/ 年");
    expect(wrapper.find(".catalogue-banner").exists()).toBe(false);
    await wrapper.find("input[type=search]").setValue("没有此产品");
    expect(wrapper.text()).toContain("未查询到该区域下的相关产品");
    wrapper.unmount();
  });
});
describe("type-specific product configuration", () => {
  it("restores button choices, OS family/version, per-option fees and cycle discounts", async () => {
    vi.useFakeTimers();
    const { wrapper } = await render(ConfigurationPage, "/catalog/1/configure");
    await vi.advanceTimersByTimeAsync(260);
    await flushPromises();
    expect(wrapper.find("input#hostname").attributes("readonly")).toBeDefined();
    expect(wrapper.findAll("input[name=config-6]")).toHaveLength(2);
    await wrapper.find('select[aria-label="系统 系列"]').setValue("debian");
    expect(wrapper.find('select[aria-label="系统 版本"]').text()).toBe("12");
    await vi.advanceTimersByTimeAsync(260);
    await flushPromises();
    expect(api.quote.mock.calls.at(-1)?.[1].configoption[5]).toBe(53);
    expect(wrapper.find(".configuration-price-table").text()).toContain(
      "内存：4 GB",
    );
    expect(wrapper.find(".configuration-price-table").text()).toContain(
      "￥3.00 初装费",
    );
    expect(wrapper.text()).toContain("客户优惠");
    expect(wrapper.text()).toContain("9折");
    expect(wrapper.find(".configuration-mobile-total").exists()).toBe(true);
    wrapper.unmount();
  });
  it("blocks unavailable quantity gaps and exposes password generation and visibility without losing real values", async () => {
    vi.useFakeTimers();
    const { wrapper } = await render(ConfigurationPage, "/catalog/1/configure");
    await vi.advanceTimersByTimeAsync(260);
    await flushPromises();
    await wrapper.find("input#configuration-4").setValue(6);
    expect(wrapper.text()).toContain("此数量不在可选区间内");
    expect(
      wrapper.find(".configuration-buy").attributes("disabled"),
    ).toBeDefined();
    await wrapper.find("input#configuration-4").setValue(8);
    await wrapper.find('[aria-label="显示密码"]').trigger("click");
    expect(wrapper.find("#host-password").attributes("type")).toBe("text");
    await wrapper.find('[aria-label="生成随机密码"]').trigger("click");
    const generated = (
      wrapper.find("#host-password").element as HTMLInputElement
    ).value;
    expect(passwordError(generated, policy)).toBe("");
    await vi.advanceTimersByTimeAsync(260);
    await flushPromises();
    await wrapper.find("form").trigger("submit");
    await flushPromises();
    expect(api.add.mock.calls[0]?.[0]).toMatchObject({
      host: "host-fixed",
      password: generated,
      configoption: { 4: "8" },
    });
    wrapper.unmount();
  });
});
it("uses real IDs and non-network country flags while preserving quantity gaps and configured password classes", () => {
  expect(
    regionChoices({
      id: 12,
      option_type: 12,
      sub: [
        {
          option_name: "日本",
          country_code: "JP",
          area: [{ id: 121, area_zh: "东京" }],
        },
      ],
    } as unknown as ConfigOption),
  ).toEqual([{ id: 121, flag: "🇯🇵", label: "日本东京" }]);
  expect(quantityError(option, 3)).toContain("2 的倍数");
  expect(quantityError(option, 6)).toContain("区间");
  expect(quantityError(option, 8)).toBe("");
  for (let i = 0; i < 8; i++)
    expect(passwordError(generatePassword(policy), policy)).toBe("");
});
