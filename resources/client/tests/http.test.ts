import { beforeEach, describe, expect, it, vi } from "vitest";
import { ApiError, request, setBearer } from "@/api/http";
import { safeReturn, safeUrl } from "@/utils/format";
import { sanitizeRichText } from "@/utils/richText";

beforeEach(() => {
  setBearer("");
  vi.unstubAllGlobals();
});
describe("same-origin JSON client", () => {
  it("keeps Bearer identity out of URL/cookies and serializes array filters", async () => {
    const fetcher = vi
      .fn()
      .mockResolvedValue(
        new Response(JSON.stringify({ status: 200, data: { ok: true } })),
      );
    vi.stubGlobal("fetch", fetcher);
    setBearer("test.jwt.token");
    await request("/hosts", {
      query: { page: 1, domainstatus: ["Active", "Pending"] },
    });
    const [url, options] = fetcher.mock.calls[0]!;
    expect(url).toBe(
      "/v1/client/hosts?page=1&domainstatus%5B%5D=Active&domainstatus%5B%5D=Pending",
    );
    expect(options.headers.get("Authorization")).toBe("Bearer test.jwt.token");
    expect(options.credentials).toBe("same-origin");
    expect(url).not.toContain("token");
  });
  it("rejects business failures even when HTTP succeeds", async () => {
    vi.stubGlobal(
      "fetch",
      vi
        .fn()
        .mockResolvedValue(
          new Response(JSON.stringify({ status: 403, msg: "forbidden" })),
        ),
    );
    await expect(request("/hosts")).rejects.toMatchObject({
      status: 403,
      message: "forbidden",
    });
  });
  it("rejects HTML responses rather than silently accepting a legacy catch-all", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(new Response("<html>login</html>")),
    );
    await expect(request("/hosts")).rejects.toBeInstanceOf(ApiError);
  });
  it("clears credentials on expiry and notifies stores", async () => {
    const expired = vi.fn();
    window.addEventListener("client:unauthenticated", expired, { once: true });
    setBearer("old");
    vi.stubGlobal(
      "fetch",
      vi
        .fn()
        .mockResolvedValue(
          new Response(JSON.stringify({ status: 405, msg: "expired" })),
        ),
    );
    await expect(request("/hosts")).rejects.toBeInstanceOf(ApiError);
    expect(expired).toHaveBeenCalledOnce();
    expect(sessionStorage.getItem("zjmf.client.bearer")).toBeNull();
  });
  it("forwards AbortSignal without retrying a mutation", async () => {
    const fetcher = vi
      .fn()
      .mockRejectedValue(new DOMException("Aborted", "AbortError"));
    vi.stubGlobal("fetch", fetcher);
    const controller = new AbortController();
    controller.abort();
    await expect(
      request("/commerce/cart/checkout", {
        method: "POST",
        body: { positions: [0] },
        signal: controller.signal,
      }),
    ).rejects.toMatchObject({ name: "AbortError" });
    expect(fetcher).toHaveBeenCalledOnce();
  });
  it("does not expire a new identity when an old request finishes late", async () => {
    let respond!: (value: Response) => void;
    vi.stubGlobal(
      "fetch",
      vi.fn(() => new Promise<Response>((resolve) => (respond = resolve))),
    );
    const expired = vi.fn();
    window.addEventListener("client:unauthenticated", expired);
    try {
      setBearer("previous-account");
      const oldRequest = request("/hosts");
      window.dispatchEvent(new Event("client:identity-changed"));
      setBearer("new-account");
      respond(new Response(JSON.stringify({ status: 405, msg: "expired" })));
      await expect(oldRequest).rejects.toBeInstanceOf(ApiError);
      expect(expired).not.toHaveBeenCalled();
      expect(sessionStorage.getItem("zjmf.client.bearer")).toBe("new-account");
    } finally {
      window.removeEventListener("client:unauthenticated", expired);
    }
  });
});
describe("untrusted output and return navigation", () => {
  it.each([
    "//evil.test",
    "/client//evil.test",
    "/client/%2f%2fevil.test",
    "/client/../login",
    "/client/%5cevil",
    "javascript:alert(1)",
  ])("rejects redirect %s", (value) => {
    expect(safeReturn(value)).toBe("/dashboard");
  });
  it("keeps client route query data", () =>
    expect(safeReturn("/client/cart?edit=0")).toBe("/cart?edit=0"));
  it.each([
    "javascript:alert(1)",
    "data:text/html,<script>x</script>",
    "//evil.test",
    "/\\evil.test",
  ])("rejects unsafe URL %s", (value) => expect(safeUrl(value)).toBe(""));
  it("preserves readable rich text while blocking scripts, event handlers and unsafe URLs", () => {
    const html = sanitizeRichText(
      '<p>Hello<br><strong>World</strong></p><img src=x onerror="alert(1)"><a href="javascript:alert(1)">bad</a><svg onload="alert(2)"></svg><iframe srcdoc="bad"></iframe>',
    );
    expect(html).toContain("<p>Hello<br><strong>World</strong></p>");
    expect(html).not.toMatch(/onerror|javascript:|svg|iframe|srcdoc|alert/);
  });
});
