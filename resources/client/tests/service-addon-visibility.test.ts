import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import AddOnsPage from "@/pages/services/AddOnsPage.vue";
const state = vi.hoisted(() => ({ request: vi.fn() }));
vi.mock("vue-router", () => ({
  useRoute: () => ({ params: { id: "41" } }),
  useRouter: () => ({ push: vi.fn() }),
}));
vi.mock("@/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/api/http")>()),
  request: state.request,
}));
vi.mock("@/stores/auth", () => ({ useAuthStore: () => ({ can: () => true }) }));
vi.mock("@/stores/checkout", () => ({
  useCheckoutStore: () => ({ capture: vi.fn() }),
}));
const wrappers: VueWrapper[] = [];
const global = { stubs: { RouterLink: { template: "<a><slot /></a>" } } };
const summary = () => ({
  host_id: 41,
  currency: { prefix: "¥", suffix: "元" },
  packets: [] as {
    id: number;
    name: string;
    capacity: number;
    price: string;
    available: boolean;
  }[],
  usage: { limit: 0, used: 0, packets: [] },
  reinstall: {
    available: false,
    allowed: false,
    used: null as number | null,
    maximum: null as number | null,
    price: null as string | null,
    message: "当前服务未开放重装次数购买",
  },
});
beforeEach(() => state.request.mockReset());
afterEach(() => wrappers.splice(0).forEach((wrapper) => wrapper.unmount()));
describe("only the current product's add-on capabilities are shown", () => {
  it.each([false, true])(
    "shows flow-only products without a misleading reinstall card (embedded=%s)",
    async (embedded) => {
      const fixture = summary();
      fixture.usage.limit = 100;
      fixture.packets = [
        {
          id: 51,
          name: "10GB流量包",
          capacity: 10,
          price: "9.00",
          available: true,
        },
      ];
      state.request.mockResolvedValue({ status: 200, data: fixture });
      const wrapper = mount(AddOnsPage, { props: { embedded }, global });
      wrappers.push(wrapper);
      await flushPromises();
      const sections = wrapper
        .findAll("section")
        .map((section) => section.text());
      expect(sections.some((text) => text.includes("流量使用情况"))).toBe(true);
      expect(sections.some((text) => text.includes("订购流量包"))).toBe(true);
      expect(sections.some((text) => text.includes("重装次数"))).toBe(false);
      expect(
        wrapper
          .findAll("button")
          .some((button) => button.text() === "购买 1 次重装次数"),
      ).toBe(false);
    },
  );
  it.each([false, true])(
    "shows reinstall-only products without flow usage or sale cards (embedded=%s)",
    async (embedded) => {
      const fixture = summary();
      fixture.reinstall = {
        available: true,
        allowed: false,
        used: 2,
        maximum: 3,
        price: "10.00",
        message: "本周可购买额外重装次数",
      };
      state.request.mockResolvedValue({ status: 200, data: fixture });
      const wrapper = mount(AddOnsPage, { props: { embedded }, global });
      wrappers.push(wrapper);
      await flushPromises();
      const sections = wrapper
        .findAll("section")
        .map((section) => section.text());
      expect(sections.some((text) => text.includes("重装次数"))).toBe(true);
      expect(
        sections.some(
          (text) =>
            text.includes("流量使用情况") || text.includes("订购流量包"),
        ),
      ).toBe(false);
      expect(
        wrapper
          .findAll("button")
          .some((button) => button.text() === "立即订购"),
      ).toBe(false);
    },
  );
  it("shows one empty state when no supported add-on or traffic information exists", async () => {
    state.request.mockResolvedValue({ status: 200, data: summary() });
    const wrapper = mount(AddOnsPage, { props: { embedded: true }, global });
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.findAll("section")).toHaveLength(1);
    expect(wrapper.text()).toContain("当前产品暂无可用附加服务");
    expect(wrapper.text()).not.toContain("当前服务未开放重装次数购买");
  });
});
