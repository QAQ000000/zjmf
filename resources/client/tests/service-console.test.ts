import { confirmAction } from "../src/composables/useOverlay";
import { mount, flushPromises } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import {
  serviceDetailFixture,
  servicePanelFixture,
} from "./service-detail-fixtures";
import ServiceDetailPage from "../src/pages/services/ServiceDetailPage.vue";
import { consoleLaunch, consolePageUrl } from "../src/modules/services/console";

const state = vi.hoisted(() => ({ request: vi.fn(), can: vi.fn() }));
const route = reactive({
  params: { id: "41" },
  query: {} as Record<string, unknown>,
});
vi.mock("vue-router", () => ({
  useRoute: () => route,
  useRouter: () => ({
    push: vi.fn(async (to) => {
      route.query = to.query;
    }),
    replace: vi.fn(async (to) => {
      route.query = to.query;
    }),
  }),
}));
vi.mock("../src/api/http", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/api/http")>()),
  request: state.request,
}));
vi.mock("../src/stores/auth", () => ({
  useAuthStore: () => ({
    can: state.can,
    bootstrap: { currency: { prefix: "￥" } },
  }),
}));
const global = {
  stubs: {
    teleport: true,
    RouterLink: { template: "<a><slot/></a>" },
    HostCategories: true,
  },
};
const token = "Synthetic+host/token=with+padding/==";
const socket = "wss://console.example.invalid/websockify?token=~";
const password = "Synthetic+VNC&password/=";

beforeEach(() => {
  vi.clearAllMocks();
  route.query = {};
  state.can.mockReturnValue(true);
  vi.mocked(confirmAction).mockResolvedValue(true);
  state.request.mockImplementation(async (path: string) => {
    if (path === "/hosts/41/presentation")
      return { status: 200, data: serviceDetailFixture("dcim") };
    if (path === "/hosts/41/panel")
      return {
        status: 200,
        data: {
          ...servicePanelFixture(),
          controls: [{ function: "rescue", name: "救援系统" }],
          console: [
            { function: "vnc", name: "VNC" },
            { function: "kvm", name: "KVM" },
          ],
        },
      };
    if (path === "/hosts/41")
      return {
        status: 200,
        data: {
          host: {
            id: 41,
            domainstatus: "Active",
            config_option: [],
            custom_field: [],
          },
        },
      };
    if (path === "/hosts/41/module")
      return {
        status: 200,
        data: [
          { function: "rescue", name: "救援系统" },
          { function: "vnc", name: "VNC" },
          { function: "kvm", name: "KVM" },
        ],
      };
    if (path === "/hosts/41/module/rescue")
      return { status: 200, msg: "救援已提交", data: {} };
    if (path === "/hosts/41/module/vnc")
      return {
        status: 200,
        data: { url: btoa(socket), password, host_token: token },
      };
    if (path === "/hosts/41/module/kvm")
      return {
        status: 200,
        name: "console",
        token,
        data: { content: "<xml>JNLP</xml>" },
      };
    throw new Error(`Unexpected API ${path}`);
  });
});
async function panel() {
  const wrapper = mount(ServiceDetailPage, { global });
  await flushPromises();
  await wrapper
    .findAll("button")
    .find((button) => button.text() === "控制面板")!
    .trigger("click");
  await flushPromises();
  return wrapper;
}

describe("console target contracts", () => {
  it("preserves base64 socket, password and host token through the console query string", () => {
    const result = consoleLaunch(
      "vnc",
      {
        data: {
          url: encodeURIComponent(btoa(socket)),
          password,
          host_token: token,
        },
      },
      41,
    )!;
    const url = new URL(result.url, "http://localhost");
    expect(url.pathname).toBe("/dcim/novnc");
    expect(url.searchParams.get("password")).toBe(password);
    expect(atob(url.searchParams.get("url")!)).toBe(socket);
    expect(url.searchParams.get("host_token")).toBe(token);
    expect(url.searchParams.get("id")).toBe("41");
    expect(url.searchParams.get("type")).toBe("dcim");
  });
  it("keeps complete server console URLs and supports legacy responses without a host token", () => {
    const page = `https://console.example.invalid/dcim/novnc?${new URLSearchParams({ url: btoa(socket), password, host_token: token })}`;
    expect(
      consoleLaunch("vnc", { data: { url: page, zjmfcloud_out_vnc: true } }, 41)
        ?.url,
    ).toBe(page);
    const legacy = new URL(
      consoleLaunch("vnc", { data: { url: btoa(socket), password } }, 41)!.url,
      "http://localhost",
    );
    expect(legacy.searchParams.get("host_token")).toBeNull();
  });
  it.each([
    "javascript:alert(1)",
    "data:text/html,<script>x</script>",
    "//evil.invalid",
    "https://user:pass@example.invalid",
    "https://example.invalid/\nLocation:x",
    "file:///etc/passwd",
    "wss://user:pass@example.invalid/vnc",
  ])("rejects unsafe or unknown console target %s", (value) => {
    expect(consolePageUrl(value)).toBe("");
    expect(
      consoleLaunch("vnc", { data: { url: value, password } }, 41),
    ).toBeNull();
  });
  it("rejects a base64 target with an executable scheme and binds JNLP downloads to a valid name/token", () => {
    expect(
      consoleLaunch(
        "vnc",
        { data: { url: btoa("javascript:alert(1)"), password } },
        41,
      ),
    ).toBeNull();
    const url = new URL(
      consoleLaunch(
        "kvm",
        { name: "console", token, data: { content: "<xml />" } },
        41,
      )!.url,
      "http://localhost",
    );
    expect(url.pathname).toBe("/dcim/download");
    expect(url.searchParams.get("token")).toBe(token);
    expect(consoleLaunch("kvm", { name: "../private", token }, 41)).toBeNull();
    expect(
      consoleLaunch("ikvm", { name: "console", token: "" }, 41),
    ).toBeNull();
  });
});

describe("explicit console and rescue interactions", () => {
  it("keeps the delivered module description in the theme confirmation without executing its markup", async () => {
    state.request.mockImplementation(async (path: string) => {
      if (path === "/hosts/41/presentation")
        return { status: 200, data: serviceDetailFixture("dcim") };
      if (path === "/hosts/41/panel")
        return {
          status: 200,
          data: {
            ...servicePanelFixture(),
            controls: [
              {
                function: "off",
                name: "关机",
                desc: "请先保存<b>运行任务</b>，然后关机",
              },
            ],
          },
        };
      if (path === "/hosts/41")
        return {
          status: 200,
          data: {
            host: {
              id: 41,
              domainstatus: "Active",
              config_option: [],
              custom_field: [],
            },
          },
        };
      if (path === "/hosts/41/module")
        return {
          status: 200,
          data: [
            {
              function: "off",
              name: "关机",
              desc: "请先保存<b>运行任务</b>，然后关机",
            },
          ],
        };
      return { status: 200, data: {} };
    });
    vi.mocked(confirmAction).mockResolvedValueOnce(false);
    const wrapper = await panel();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "关机")!
      .trigger("click");
    await flushPromises();
    expect(confirmAction).toHaveBeenCalledWith(
      expect.objectContaining({
        title: "关机确认",
        message: "请先保存运行任务，然后关机",
        tone: "danger",
      }),
    );
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "PUT"),
    ).toHaveLength(0);
    wrapper.unmount();
  });
  it("cancels rescue without HTTP mutation then submits the explicitly selected Windows id", async () => {
    const wrapper = await panel();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "救援系统")!
      .trigger("click");
    await flushPromises();
    expect(wrapper.find("[role=dialog]").exists()).toBe(true);
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "PUT"),
    ).toHaveLength(0);
    await wrapper
      .findAll("[role=dialog] button")
      .find((button) => button.text() === "取消")!
      .trigger("click");
    await flushPromises();
    expect(
      state.request.mock.calls.filter((call) => call[1]?.method === "PUT"),
    ).toHaveLength(0);
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "救援系统")!
      .trigger("click");
    await wrapper.find("[role=dialog] select").setValue("2");
    await wrapper.find("[role=dialog] form").trigger("submit");
    await flushPromises();
    expect(state.request).toHaveBeenCalledWith("/hosts/41/module/rescue", {
      method: "PUT",
      body: { rescue_id: 2 },
    });
    expect(wrapper.find("[role=dialog]").exists()).toBe(false);
    wrapper.unmount();
  });
  it("presents a clickable VNC launch with the host token instead of opening an asynchronous popup", async () => {
    const popup = vi.spyOn(window, "open").mockImplementation(() => {
      throw new Error("An async operation must not open a popup");
    });
    const wrapper = await panel();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "VNC")!
      .trigger("click");
    await flushPromises();
    const link = wrapper
      .findAll("a")
      .find((anchor) => anchor.text() === "打开 VNC 控制台")!;
    expect(link.exists()).toBe(true);
    expect(link.attributes("target")).toBe("_blank");
    expect(link.attributes("rel")).toContain("noopener");
    expect(
      new URL(link.attributes("href")!, "http://localhost").searchParams.get(
        "host_token",
      ),
    ).toBe(token);
    expect(popup).not.toHaveBeenCalled();
    wrapper.unmount();
  });
  it("turns the real KVM name/token envelope into a signed JNLP download link", async () => {
    const wrapper = await panel();
    await wrapper
      .findAll("button")
      .find((button) => button.text() === "KVM")!
      .trigger("click");
    await flushPromises();
    const link = wrapper
      .findAll("a")
      .find((anchor) => anchor.text() === "下载 KVM 控制台（JNLP）")!;
    expect(
      new URL(link.attributes("href")!, "http://localhost").searchParams.get(
        "name",
      ),
    ).toBe("console");
    expect(
      new URL(link.attributes("href")!, "http://localhost").searchParams.get(
        "token",
      ),
    ).toBe(token);
    expect(wrapper.find("xml").exists()).toBe(false);
    wrapper.unmount();
  });
});

vi.mock("../src/composables/useOverlay", async (importOriginal) => ({
  ...(await importOriginal<typeof import("../src/composables/useOverlay")>()),
  confirmAction: vi.fn(async () => true),
}));
