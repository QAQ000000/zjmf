import { mount, flushPromises } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { describe, expect, it } from "vitest";
import NavigationTree from "@/components/NavigationTree.vue";
import { mapNavigation } from "@/utils/navigation";

const source = [
  {
    id: 1,
    name: "产品中心",
    url: "#",
    fa_icon: "fas fa-server",
    tag: "NEW",
    child: [
      {
        id: 2,
        name: "云服务器",
        url: "/service?cate_id=28",
        tag: "<img src=x onerror=alert(1)>",
      },
      { id: 3, name: "物理服务器", url: "/service?cate_id=32" },
    ],
  },
];
async function render(path: string, collapsed = false) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: "/:pathMatch(.*)*", component: { template: "<div />" } }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(NavigationTree, {
    props: {
      items: mapNavigation(source, () => true, "https://panel.test"),
      collapsed,
    },
    global: { plugins: [router] },
  });
  await flushPromises();
  return { wrapper, router };
}
describe("navigation hierarchy matches the current page", () => {
  it("opens the active ancestor, distinguishes category queries and renders icons and tags as text", async () => {
    const { wrapper, router } = await render("/services?cate_id=28");
    expect(wrapper.get("button").attributes("aria-expanded")).toBe("true");
    expect(wrapper.find("svg.lucide-server").exists()).toBe(true);
    expect(wrapper.get('a[href="/services?cate_id=28"]').classes()).toContain(
      "is-active",
    );
    expect(
      wrapper.get('a[href="/services?cate_id=32"]').classes(),
    ).not.toContain("is-active");
    expect(wrapper.find("img").exists()).toBe(false);
    expect(wrapper.text()).toContain("<img src=x onerror=alert(1)>");
    await wrapper.get("button").trigger("click");
    expect(wrapper.get("button").attributes("aria-expanded")).toBe("false");
    await router.push("/services?cate_id=32");
    await flushPromises();
    expect(wrapper.get("button").attributes("aria-expanded")).toBe("true");
    expect(wrapper.get('a[href="/services?cate_id=32"]').classes()).toContain(
      "is-active",
    );
    wrapper.unmount();
  });
  it("keeps the collapsed branch reachable through its titled parent and child links", async () => {
    const { wrapper } = await render("/catalog", true);
    expect(wrapper.classes()).toContain("is-collapsed");
    expect(wrapper.get("button").attributes("title")).toBe("产品中心");
    expect(wrapper.findAll("a")).toHaveLength(2);
    wrapper.unmount();
  });
});
