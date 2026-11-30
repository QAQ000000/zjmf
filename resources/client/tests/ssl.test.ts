import { confirmAction } from "../src/composables/useOverlay";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { mount, flushPromises } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { request, downloadFile } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import SslPage from "@/pages/services/SslPage.vue";
vi.mock("@/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/api/http")>();
  return { ...actual, request: vi.fn(), downloadFile: vi.fn() };
});
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
const fixture = {
  host: {
    id: 91,
    name: "TLS Certificate",
    status: "Issue_Active",
    domain: "example.test",
    invoice_id: 31,
  },
  order: {
    used_domainNames: "example.test",
    lastname: "Owner",
    firstname: "Fixture",
    email: "owner@example.test",
    telephone: "13800000000",
    is_csr: 0,
  },
  product: { brand_name: "Fixture CA", cert_type: "DV" },
  downloadable: true,
  countries: [{ iso: "CN", name_zh: "中国" }],
};
async function render(contact = false) {
  const pinia = createPinia();
  setActivePinia(pinia);
  const auth = useAuthStore();
  auth.token = "fixture-bearer";
  auth.bootstrap = {
    site: { name: "站点", logo: "" },
    auth: {
      authenticated: true,
      contact_id: contact ? 41 : 0,
      permissions: ["products"],
    },
    user: { id: 7, username: "Owner" },
    currency: null,
    navigation: [],
    unread: { total: 0, types: [] },
    features: {},
    locale: "chinese",
  };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: "/services/:id/ssl", component: SslPage }],
  });
  await router.push("/services/91/ssl");
  wrapper = mount(SslPage, { global: { plugins: [pinia, router] } });
  await flushPromises();
  return wrapper;
}
function button(text: string) {
  return wrapper!.findAll("button").find((item) => item.text() === text)!;
}
beforeEach(() => {
  mocked.mockReset();
  vi.mocked(downloadFile).mockReset();
  vi.mocked(confirmAction).mockResolvedValue(true);
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.restoreAllMocks();
});
describe("Dedicated SSL certificate workflow", () => {
  it("downloads through the private Bearer helper and hides managing controls from products-only contacts", async () => {
    mocked.mockResolvedValue({ status: 200, data: fixture });
    await render();
    await button("下载证书").trigger("click");
    await flushPromises();
    expect(downloadFile).toHaveBeenCalledWith(
      "/hosts/91/ssl/download",
      "ssl-certificate-91.zip",
    );
    wrapper?.unmount();
    wrapper = undefined;
    const page = await render(true);
    expect(page.text()).toContain("Fixture CA");
    expect(page.text()).not.toContain("下载证书");
    expect(page.text()).not.toContain("重新签发");
  });
  it("preserves CSR, domain and contact fields when submitting the fixed issue action", async () => {
    mocked
      .mockResolvedValueOnce({ status: 200, data: fixture })
      .mockResolvedValueOnce({
        status: 200,
        data: { flex_num: 3, is_companyInfo: 0, algorithm_tips: "RSA 2048" },
      })
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({ status: 200, data: fixture });
    const page = await render();
    await button("重新签发").trigger("click");
    await flushPromises();
    await page
      .get("#ssl-domains")
      .setValue("www.example.test\napi.example.test");
    await page.get("#ssl-csr-mode").setValue("1");
    await page
      .get("#ssl-csr")
      .setValue(
        "-----BEGIN CERTIFICATE REQUEST-----\nfixture\n-----END CERTIFICATE REQUEST-----",
      );
    await page.get("form").trigger("submit");
    await flushPromises();
    const body = mocked.mock.calls.find(
      (item) => item[0] === "/hosts/91/ssl/actions/issue",
    )?.[1]?.body;
    expect(body).toMatchObject({
      used_domainNames: "example.test",
      domainNames: "www.example.test\napi.example.test",
      is_csr: 1,
      csr_text: expect.stringContaining("BEGIN CERTIFICATE REQUEST"),
      email: "owner@example.test",
      telephone: "13800000000",
    });
    expect(body).not.toHaveProperty("uid");
    expect(body).not.toHaveProperty("func");
    expect(page.text()).toContain("证书申请已提交");
  });
  it("escapes provider DNS text and sends only the fixed validation method contract", async () => {
    const verification = {
      list: [{ dnsNames: "example.test", status: 2001 }],
      info: {
        dnsNames: "example.test",
        dcvMethod: "dns",
        recordType: "TXT",
        hostRecord: "_validation",
        hashValue: "<img src=x onerror=alert(1)>",
      },
    };
    mocked
      .mockResolvedValueOnce({ status: 200, data: fixture })
      .mockResolvedValueOnce({ status: 200, data: verification })
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({
        status: 200,
        data: {
          ...verification,
          info: {
            ...verification.info,
            dcvMethod: "file",
            filePath: "/.well-known/pki-validation",
            fileName: "token.txt",
          },
        },
      });
    const page = await render();
    await button("域名验证").trigger("click");
    await flushPromises();
    expect(page.text()).toContain("<img src=x onerror=alert(1)>");
    expect(page.find("img").exists()).toBe(false);
    expect(page.find('#ssl-verify-method option[value="email"]').exists()).toBe(
      false,
    );
    await page.get("#ssl-verify-method").setValue("file");
    await flushPromises();
    expect(mocked).toHaveBeenCalledWith(
      "/hosts/91/ssl/actions/replaceDcvMethod",
      {
        method: "POST",
        body: { domainName: "example.test", verifyMethod: "file" },
      },
    );
    expect(page.text()).toContain("token.txt");
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
