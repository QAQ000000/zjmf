import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { useAuthStore } from "@/stores/auth";
import { setBearer } from "@/api/http";
import type { BootstrapData } from "@/api/types";

const data = (
  id: number,
  contact = 0,
  permissions: string[] = [],
): BootstrapData => ({
  site: { name: "站点", logo: "" },
  auth: { authenticated: id > 0, contact_id: contact, permissions },
  user: id ? { id, username: `user-${id}` } : null,
  currency: null,
  navigation: [],
  unread: { total: 0, types: [] },
  features: {},
  locale: "chinese",
});
function response(value: BootstrapData) {
  return new Response(JSON.stringify({ status: 200, data: value }));
}
beforeEach(() => {
  sessionStorage.clear();
  setBearer("");
  setActivePinia(createPinia());
});
afterEach(() => vi.unstubAllGlobals());
describe("one authentication state for client and cart", () => {
  it("shares one in-flight bootstrap across simultaneous page consumers", async () => {
    sessionStorage.setItem("zjmf.client.bearer", "account-a");
    let resolve!: (response: Response) => void;
    const fetcher = vi.fn(
      () =>
        new Promise<Response>((r) => {
          resolve = r;
        }),
    );
    vi.stubGlobal("fetch", fetcher);
    const auth = useAuthStore(),
      first = auth.initialize(),
      second = auth.initialize();
    resolve(response(data(7)));
    await Promise.all([first, second]);
    expect(fetcher).toHaveBeenCalledOnce();
    expect(auth.user?.id).toBe(7);
  });
  it("never restores an old account from a bootstrap arriving after logout", async () => {
    sessionStorage.setItem("zjmf.client.bearer", "account-a");
    let resolve!: (response: Response) => void;
    vi.stubGlobal(
      "fetch",
      vi.fn(
        () =>
          new Promise<Response>((r) => {
            resolve = r;
          }),
      ),
    );
    const auth = useAuthStore(),
      pending = auth.initialize();
    auth.clear();
    resolve(response(data(7)));
    await pending;
    expect(auth.user).toBeNull();
    expect(auth.token).toBe("");
    expect(auth.pending).toBe(false);
  });
  it("exposes only the real contact permission keys", async () => {
    sessionStorage.setItem("zjmf.client.bearer", "contact-a");
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValue(response(data(7, 23, ["orders"]))),
    );
    const auth = useAuthStore();
    await auth.initialize();
    expect(auth.can("orders")).toBe(true);
    expect(auth.can("manageproducts")).toBe(false);
    expect(auth.can("invoices")).toBe(false);
  });
  it("drops an expired stored credential when the server returns a guest bootstrap", async () => {
    sessionStorage.setItem("zjmf.client.bearer", "expired");
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(response(data(0))));
    const auth = useAuthStore();
    await auth.initialize();
    expect(auth.isAuthenticated).toBe(false);
    expect(auth.token).toBe("");
  });
});
