import { describe, expect, it } from "vitest";
import { mapNavigation } from "@/utils/navigation";
describe("Customized client navigation", () => {
  it("preserves nested child hierarchy and maps product groups into category-filtered SPA routes", () => {
    const tree = mapNavigation(
      [
        {
          id: 1,
          name: "产品",
          url: "#",
          child: [
            { id: 2, name: "云服务", url: "/service?groupid=28" },
            { id: 3, name: "服务器", url: "service?id=32" },
          ],
        },
      ],
      () => true,
      "https://panel.example.test",
    );
    expect(tree[0]?.kind).toBe("group");
    expect(tree[0]?.children.map((item) => item.to)).toEqual([
      "/services?cate_id=28",
      "/services?cate_id=32",
    ]);
  });
  it("converts only known pages and preserves controlled external or legacy navigation", () => {
    const tree = mapNavigation(
      [
        { name: "商城", url: "cart" },
        { name: "已选商品", url: "/cart?action=viewcart" },
        { name: "配置", url: "/cart?action=configureproduct&pid=44" },
        { name: "合作站", url: "https://help.example.test/faq" },
        { name: "插件页面", url: "/addons?plugin=example" },
      ],
      () => true,
      "https://panel.example.test",
    );
    expect(tree.map((item) => [item.kind, item.to])).toEqual([
      ["router", "/catalog"],
      ["router", "/cart"],
      ["router", "/catalog/44/configure"],
      ["link", "https://help.example.test/faq"],
      ["link", "/addons?plugin=example"],
    ]);
  });
  it("rejects active URL schemes and hides mapped pages without contact permissions", () => {
    const tree = mapNavigation(
      [
        { name: "执行", url: "javascript:alert(1)" },
        { name: "伪造", url: "java\tscript:alert(1)" },
        { name: "资料", url: "/details" },
        { name: "产品", url: "/service?groupid=28" },
        { name: "帮助", url: "/knowledgebase" },
      ],
      (permission) => permission === "products",
      "https://panel.example.test",
    );
    expect(tree.map((item) => item.title)).toEqual(["产品", "帮助"]);
  });
});

it("preserves catalog category selection without forwarding arbitrary legacy query parameters", () => {
  const tree = mapNavigation(
    [{ name: "云产品", url: "/cart?fid=4&gid=9&uid=123&script=evil" }],
    () => true,
    "https://panel.example.test",
  );
  expect(tree[0]?.to).toBe("/catalog?fid=4&gid=9");
});
