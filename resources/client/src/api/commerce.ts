import { request } from "./http";

export interface Currency {
  id: number;
  code?: string;
  prefix?: string;
  suffix?: string;
}
export interface CatalogueProduct {
  id: number;
  name: string;
  description: string;
  price: string | null;
  original_price?: string | null;
  trial?: { price: string; duration: number; unit: "day" | "hour" } | null;
  billingcycle: string;
  billingcycle_label: string;
  stock_control: boolean;
  stock: number;
}
export interface CatalogueGroup {
  id: number;
  name: string;
  headline: string;
  tagline: string;
  products: CatalogueProduct[];
}
export interface Catalogue {
  categories: { id: number; name: string; groups: CatalogueGroup[] }[];
  currency: Currency;
  checkout_currency: Currency;
}
export interface SubOption {
  id?: number;
  option_name?: string;
  version?: string;
  area?: string;
  show_pricing?: string;
  child?: SubOption[];
  [key: string]: unknown;
}
export interface ConfigOption {
  id: number;
  option_name: string;
  option_type: number;
  notes?: string;
  unit?: string;
  qty_minimum?: number;
  qty_maximum?: number;
  qty_stage?: number;
  linkage_pid?: number;
  linkage_top_pid?: number;
  sub_parents?: Record<string, number>;
  sub?: SubOption[] | Record<string, SubOption>;
  [key: string]: unknown;
}
export interface ConfigRule {
  id: number;
  config_id: number;
  relation_id: number;
  type: "condition" | "result";
  relation: "seq" | "sneq";
  sub_id: Record<string, { qty_minimum?: number; qty_maximum?: number }>;
}
export interface Configuration {
  product: {
    id: number;
    name: string;
    description: string;
    type: string;
    allow_quantity: boolean;
    stock_control: boolean;
    stock: number;
    hostname: { show: boolean; value: string };
    password: { show: boolean; value: string; rules?: PasswordRules };
  };
  currency: Currency;
  cycles: {
    billingcycle: string;
    billingcycle_zh: string;
    price: string;
    setup_fee: string;
    cycle_discount?: string | number;
  }[];
  billingcycle: string;
  options: ConfigOption[];
  rules?: ConfigRule[];
  custom_fields: {
    id: number;
    fieldname: string;
    description?: string;
    fieldtype: string;
    fieldoptions?: string;
    required?: number;
    [key: string]: unknown;
  }[];
  capabilities: {
    configuration: boolean;
    v10_module: boolean;
    module_notice: string;
  };
  values?: {
    configoptions?: Record<string, string | number>;
    customfield?: Record<string, string | number>;
    os?: Record<string, string>;
    host?: string;
    password?: string;
    qty: number;
    hostid?: number;
  };
}
export interface CartLine {
  position: number;
  productid: number;
  productsname: string;
  qty: number;
  allow_qty: number;
  billingcycle: string;
  billingcycle_desc?: string;
  pricing?: string;
  setup_pricing?: string;
  total_sale?: string;
  product_pricing?: string;
  saleproducts?: string;
  host?: string;
  type?: { type: number; bates: string | number };
  configuration?: { label: string; value: string }[];
  configoptions?: Record<string, unknown>;
  [key: string]: unknown;
}
export interface Cart {
  account?: {
    username: string;
    email: string;
    phonenumber: string;
    address: string;
  } | null;
  finance?: {
    balance: string;
    credit_enabled: boolean;
    credit_balance: string;
  } | null;
  items: CartLine[];
  currency: Currency;
  total: string;
  revision: string;
  raw_count: number;
  promotion: {
    promo: string;
    promo_desc?: string;
    promo_price?: string;
  } | null;
  promotion_error?: string;
  gateways: { name: string; title: string; author_url?: string }[];
  default_gateway: string;
}
export interface Quote {
  currency: Currency;
  billingcycle: string;
  quantity: number;
  total: string;
  sale_total: string;
  setup_fee: string;
  details: {
    product_price?: string;
    product_setup_fee?: string;
    child: {
      option_name: string;
      suboption_name: string;
      suboption_price?: string;
      suboption_setup_fee?: string;
      qty?: string | number;
      icon_flag?: string;
      icon_os?: number;
      [key: string]: unknown;
    }[];
  };
}
export interface PasswordRules {
  length: number;
  upper: boolean;
  lower: boolean;
  number: boolean;
  special: boolean;
}
export type PaymentIntent =
  | { type: "redirect"; url: string }
  | { type: "qr"; value: string }
  | { type: "document"; document: string };
export interface Invoice {
  currency: Currency;
  credit: string;
  client?: { is_open_credit_limit: number; credit_limit_balance: string };
  detail: {
    id: number;
    status: string;
    status_zh?: string;
    total: string;
    subtotal?: string;
    credit?: string;
    payment: string;
    username?: string;
    [key: string]: unknown;
  };
  invoice_items?: { description: string; amount: string }[];
  gateway_list?: { name: string; title: string }[];
  [key: string]: unknown;
}
export interface Payment {
  invoiceid: number;
  payment: string;
  total: string;
  credit: string;
  gateway_list: { name: string; title: string }[];
  client?: { is_open_credit_limit: number; credit_limit_balance: string };
  intent?: PaymentIntent;
}
export interface PaymentStatus {
  state: "pending" | "paid" | "closed";
  invoice_id: number;
  host_ids: number[];
}
export const commerce = {
  catalogue: (signal?: AbortSignal) =>
    request<Catalogue>("/commerce/catalog", { signal }),
  configuration: (id: number, cycle = "", signal?: AbortSignal) =>
    request<Configuration>(`/commerce/products/${id}/configuration`, {
      query: { billingcycle: cycle },
      signal,
    }),
  quote: (id: number, body: unknown, signal?: AbortSignal) =>
    request<Quote>(`/commerce/products/${id}/quote`, {
      method: "POST",
      body,
      signal,
    }),
  cart: () => request<Cart>("/commerce/cart"),
  add: (body: unknown) =>
    request("/commerce/cart/items", { method: "POST", body }),
  editPage: (position: number) =>
    request<Configuration>(`/commerce/cart/items/${position}`),
  edit: (position: number, body: unknown) =>
    request(`/commerce/cart/items/${position}`, { method: "PUT", body }),
  quantity: (position: number, qty: number) =>
    request<Cart>(`/commerce/cart/items/${position}/quantity`, {
      method: "PUT",
      body: { qty },
    }),
  remove: (position: number) =>
    request<Cart>(`/commerce/cart/items/${position}`, { method: "DELETE" }),
  clear: () => request<Cart>("/commerce/cart", { method: "DELETE" }),
  promotion: (promo: string) =>
    request<Cart>("/commerce/cart/promotion", {
      method: "POST",
      body: { promo },
    }),
  removePromotion: () =>
    request<Cart>("/commerce/cart/promotion", { method: "DELETE" }),
  checkout: (body: unknown) =>
    request<{ invoiceid?: number; hostid?: number[]; url?: string }>(
      "/commerce/cart/checkout",
      { method: "POST", body },
    ),
  invoice: (id: number) => request<Invoice>(`/commerce/invoices/${id}`),
  payment: (id: number, payment: string, prepare_only = false) =>
    request<Payment>(`/commerce/invoices/${id}/payment`, {
      method: "POST",
      body: { payment, prepare_only },
    }),
  status: (id: number) =>
    request<PaymentStatus>(`/commerce/invoices/${id}/status`),
  balance: (id: number) =>
    request(`/commerce/invoices/${id}/balance`, { method: "POST" }),
  removeBalance: (id: number) =>
    request(`/commerce/invoices/${id}/balance`, { method: "DELETE" }),
  credit: (id: number) =>
    request(`/commerce/invoices/${id}/credit`, { method: "POST" }),
};
