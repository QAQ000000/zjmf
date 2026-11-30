import { confirmAction } from "../src/composables/useOverlay";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { mount, flushPromises } from "@vue/test-utils";
import type { VueWrapper } from "@vue/test-utils";
import { createMemoryHistory, createRouter } from "vue-router";
import { request } from "@/api/http";
import TransfersPage from "@/pages/services/TransfersPage.vue";
vi.mock("@/api/http", async (importOriginal) => {
  const actual = await importOriginal<typeof import("@/api/http")>();
  return { ...actual, request: vi.fn() };
});
const mocked = vi.mocked(request);
let wrapper: VueWrapper | undefined;
async function render() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: "/transfers", component: TransfersPage }],
  });
  await router.push("/transfers");
  wrapper = mount(TransfersPage, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}
beforeEach(() => {
  mocked.mockReset();
  vi.mocked(confirmAction).mockResolvedValue(true);
});
afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
  vi.restoreAllMocks();
});
describe("Core product transfer workflows", () => {
  it("only offers recipient actions for incoming pending records", async () => {
    const item = {
      id: 4,
      host_id: 91,
      product_name: "Cloud",
      domain: "server",
      sender: "A",
      receiver: "B",
      remarks: "Transfer",
      direction: "incoming",
      status: 0,
      create_time: 1,
    };
    mocked
      .mockResolvedValueOnce({ status: 200, data: { list: [item], total: 1 } })
      .mockResolvedValueOnce({ status: 200, data: {} })
      .mockResolvedValueOnce({
        status: 200,
        data: { list: [{ ...item, status: 1 }], total: 1 },
      });
    const page = await render();
    expect(page.text()).not.toContain("取消申请");
    await page
      .findAll("button")
      .find((button) => button.text() === "接收")!
      .trigger("click");
    await flushPromises();
    expect(mocked).toHaveBeenCalledWith("/transfers/4/accept", {
      method: "POST",
    });
    expect(page.text()).toContain("已完成");
  });
  it("requires a looked-up recipient and clears confirmation when the account text changes", async () => {
    mocked
      .mockResolvedValueOnce({ status: 200, data: { list: [], total: 0 } })
      .mockResolvedValueOnce({
        status: 200,
        data: { hosts: [{ id: 91, product_name: "Cloud", domain: "server" }] },
      })
      .mockResolvedValueOnce({
        status: 200,
        data: { id: 8, username: "Receiver" },
      });
    const page = await render();
    await page
      .findAll("button")
      .find((button) => button.text() === "发起产品转移")!
      .trigger("click");
    await flushPromises();
    await page.get("#transfer-host").setValue("91");
    await page.get("#transfer-recipient").setValue("receiver@example.test");
    const submit = () =>
      page
        .findAll("button")
        .find((button) => button.text() === "确认发起转移")!;
    expect(submit().attributes("disabled")).toBeDefined();
    await page
      .findAll("button")
      .find((button) => button.text() === "查找账号")!
      .trigger("click");
    await flushPromises();
    expect(submit().attributes("disabled")).toBeUndefined();
    await page.get("#transfer-recipient").setValue("other@example.test");
    expect(submit().attributes("disabled")).toBeDefined();
  });
  it("sends only explicit host and confirmed recipient IDs, never a frontend authentication uid", async () => {
    mocked
      .mockResolvedValueOnce({ status: 200, data: { list: [], total: 0 } })
      .mockResolvedValueOnce({
        status: 200,
        data: { hosts: [{ id: 91, product_name: "Cloud" }] },
      })
      .mockResolvedValueOnce({
        status: 200,
        data: { id: 8, username: "Receiver" },
      })
      .mockResolvedValueOnce({ status: 200, data: { id: 4 } })
      .mockResolvedValueOnce({ status: 200, data: { list: [], total: 0 } });
    const page = await render();
    await page
      .findAll("button")
      .find((button) => button.text() === "发起产品转移")!
      .trigger("click");
    await flushPromises();
    await page.get("#transfer-host").setValue("91");
    await page.get("#transfer-recipient").setValue("receiver@example.test");
    await page
      .findAll("button")
      .find((button) => button.text() === "查找账号")!
      .trigger("click");
    await flushPromises();
    await page.get("#transfer-remarks").setValue("移交账号");
    await page.get("form").trigger("submit");
    await flushPromises();
    expect(mocked).toHaveBeenCalledWith("/transfers", {
      method: "POST",
      body: { host_id: 91, transfer_uid: 8, remarks: "移交账号" },
    });
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
