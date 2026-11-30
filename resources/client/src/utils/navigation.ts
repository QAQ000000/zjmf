export interface ClientNavigation {
  id: string;
  title: string;
  kind: "router" | "link" | "group";
  to: string;
  children: ClientNavigation[];
  icon?: string;
  tag?: string;
}
const permissions: Record<string, string> = {
  dashboard: "",
  services: "products",
  transfers: "manageproducts",
  billing: "invoices",
  payment: "invoices",
  balance: "invoices",
  transactions: "invoices",
  credit: "invoices",
  invoices: "invoices",
  contracts: "profile",
  tickets: "tickets",
  profile: "profile",
  contacts: "contacts",
  security: "profile",
  api: "profile",
  verification: "profile",
  affiliates: "affiliates",
};
const legacyPages: Record<string, string> = {
  clientarea: "/dashboard",
  billing: "/billing",
  viewbilling: "/billing",
  combinebilling: "/billing",
  transaction: "/transactions",
  credit: "/credit",
  creditlimit: "/credit",
  creditdetail: "/credit",
  addfunds: "/balance/add",
  contract: "/contracts",
  contracthost: "/contracts",
  invoicelist: "/invoices",
  invoiceaddress: "/invoices",
  invoicecompany: "/invoices",
  supporttickets: "/tickets",
  submitticket: "/tickets/new",
  viewticket: "/tickets",
  details: "/profile",
  security: "/security",
  verified: "/verification",
  apimanage: "/api",
  affiliates: "/affiliates",
  message: "/messages",
  systemlog: "/logs?type=system",
  loginlog: "/logs?type=login",
  apilog: "/logs?type=api",
  knowledgebase: "/knowledgebase",
  knowledgebaselist: "/knowledgebase",
  knowledgebaseview: "/knowledgebase",
  news: "/news",
  newslist: "/news",
  newsview: "/news",
  downloads: "/downloads",
};
function positive(value: string | null): string {
  return value && /^[1-9]\d*$/.test(value) ? value : "";
}
function destination(
  raw: unknown,
  origin: string,
): { kind: ClientNavigation["kind"]; to: string } | null {
  if (typeof raw !== "string" || !raw || raw === "#") return null;
  if (
    /[\\\u0000-\u0020]/.test(raw) ||
    (/^\w[^:/?#]*:/i.test(raw) && !/^https?:\/\//i.test(raw))
  )
    return null;
  let url: URL;
  try {
    url = new URL(raw, `${origin}/`);
  } catch {
    return null;
  }
  if (
    !["http:", "https:"].includes(url.protocol) ||
    url.username ||
    url.password
  )
    return null;
  if (url.origin !== origin) return { kind: "link", to: url.href };
  const pathname = url.pathname
    .replace(/\.(?:html?|php)$/i, "")
    .replace(/^\/+|\/+$/g, "");
  if (pathname === "client" || pathname.startsWith("client/"))
    return {
      kind: "router",
      to: `/${pathname.slice("client".length).replace(/^\//, "")}${url.search}${url.hash}`,
    };
  if (
    /^service(?:_(?:cdn|cloud|cloud_server|domain|hosting|product|server|sms|soft|ssl))?$/.test(
      pathname,
    )
  ) {
    const id = positive(
      url.searchParams.get("groupid") ??
        url.searchParams.get("id") ??
        url.searchParams.get("cate_id"),
    );
    return { kind: "router", to: `/services${id ? `?cate_id=${id}` : ""}` };
  }
  if (pathname === "servicedetail") {
    const id = positive(url.searchParams.get("id"));
    return { kind: "router", to: id ? `/services/${id}` : "/services" };
  }
  if (pathname === "cart") {
    const action = url.searchParams.get("action");
    const id = positive(url.searchParams.get("pid"));
    if (action === "configureproduct" && id)
      return { kind: "router", to: `/catalog/${id}/configure` };
    if (action === "viewcart") return { kind: "router", to: "/cart" };
    const params = new URLSearchParams();
    for (const key of ["fid", "gid"]) {
      const value = positive(url.searchParams.get(key));
      if (value) params.set(key, value);
    }
    return { kind: "router", to: `/catalog${params.size ? `?${params}` : ""}` };
  }
  const mapped = legacyPages[pathname];
  if (mapped) {
    if (["viewbilling", "newsview", "knowledgebaseview"].includes(pathname)) {
      const id = positive(url.searchParams.get("id"));
      return { kind: "router", to: id ? `${mapped}/${id}` : mapped };
    }
    // Work order links use the external tid, which must not be mistaken for the new internal id.
    return { kind: "router", to: mapped };
  }
  return { kind: "link", to: `${url.pathname}${url.search}${url.hash}` };
}
/** Keep the server's customized hierarchy; only recognized pages are converted to SPA links. */
export function mapNavigation(
  source: readonly unknown[],
  can: (permission: string) => boolean,
  origin = window.location.origin,
): ClientNavigation[] {
  const visit = (items: readonly unknown[], depth = 0): ClientNavigation[] => {
    if (depth > 8) return [];
    return items.flatMap((value, index) => {
      if (!value || typeof value !== "object") return [];
      const item = value as Record<string, unknown>;
      const children = visit(
        Array.isArray(item.child)
          ? item.child
          : Array.isArray(item.children)
            ? item.children
            : [],
        depth + 1,
      );
      const title = typeof item.name === "string" ? item.name : "";
      if (!title) return [];
      const target = destination(item.url ?? item.href, origin);
      if (target?.kind === "router") {
        const root = target.to.split(/[/?#]/)[1] ?? "";
        const permission = permissions[root];
        if (permission && !can(permission)) return children;
      }
      if (!target && !children.length) return [];
      return [
        {
          id: String(item.id ?? `${depth}-${index}`),
          title,
          kind: children.length ? "group" : target!.kind,
          to: target?.to ?? "",
          children,
          ...(typeof item.fa_icon === "string" && item.fa_icon
            ? { icon: item.fa_icon }
            : {}),
          ...(typeof item.tag === "string" && item.tag
            ? { tag: item.tag }
            : {}),
        },
      ];
    });
  };
  return visit(source);
}
