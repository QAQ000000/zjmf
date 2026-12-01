export interface BootstrapUser {
  id: number;
  username: string;
  email?: string;
  avatar?: string;
  credit?: string | null;
}
export interface NavigationItem {
  id?: number;
  name: string;
  url?: string;
  href?: string;
  children?: NavigationItem[];
  child?: NavigationItem[];
  fa_icon?: string;
  tag?: string;
}
export interface BootstrapData {
  site: {
    name: string;
    logo: string;
    home_logo?: string;
    terms_url?: string;
    privacy_url?: string;
    login_background?: string;
    login_heading?: string;
    login_description?: string;
  };
  auth: { authenticated: boolean; contact_id: number; permissions: string[] };
  user: BootstrapUser | null;
  currency: {
    id: number;
    code?: string;
    prefix: string;
    suffix: string;
  } | null;
  navigation: NavigationItem[];
  unread: { total: number; types: { type: number; count: number }[] };
  features: Record<string, boolean | string | number>;
  labels?: {
    invoice_type?: Record<string, string>;
    billing_cycle?: Record<string, string>;
    domain_status?: Record<string, string>;
    pay_type?: Record<string, string>;
  };
  locale: string;
}
