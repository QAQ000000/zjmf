// Browser contracts are isolated fixtures. Real database/authorization paths are tested by PHPUnit.
export const currency = { id: 1, code: "CNY", prefix: "¥", suffix: "元" };
export const permissions = [
  "profile",
  "contacts",
  "products",
  "manageproducts",
  "orders",
  "invoices",
  "tickets",
  "affiliates",
];
export const bootstrap = (authenticated) => ({
  site: {
    name: "智简魔方",
    logo: "",
    home_logo: "",
    terms_url: "/terms",
    login_heading: "连接每一份可能",
    login_description: "稳定可靠的云服务，尽在用户中心。",
  },
  auth: {
    authenticated,
    contact_id: 0,
    permissions: authenticated ? permissions : [],
  },
  user: authenticated
    ? {
        id: 7,
        username: "测试客户",
        email: "client@example.test",
        credit: "128.00",
      }
    : null,
  currency,
  navigation: [],
  unread: { total: authenticated ? 2 : 0, types: [] },
  features: { contracts: true, recharge: true, registration: true },
  labels: {
    billing_cycle: {
      monthly: "月付",
      annually: "年付",
      onetime: "一次性",
      free: "免费",
    },
    invoice_type: { product: "产品", renew: "续费", upgrade: "产品升降级" },
  },
  locale: "chinese",
});
export const configuration = {
  product: {
    id: 1,
    name: "云服务器 · 标准型",
    description: "<p>稳定算力 · 弹性配置</p>",
    type: "dcimcloud",
    allow_quantity: true,
    stock_control: true,
    stock: 20,
    hostname: { show: false, value: "" },
    password: { show: false, value: "" },
  },
  currency,
  cycles: [
    {
      billingcycle: "monthly",
      billingcycle_zh: "月付",
      price: "24.00",
      setup_fee: "0.00",
    },
  ],
  billingcycle: "monthly",
  options: [
    {
      id: 1,
      option_name: "CPU 核心",
      option_type: 1,
      sub: [
        { id: 11, option_name: "2 核" },
        { id: 12, option_name: "4 核" },
      ],
    },
  ],
  custom_fields: [],
  capabilities: { configuration: true, v10_module: false, module_notice: "" },
};
export const host = {
  id: 1,
  type: "dcimcloud",
  product_name: "云服务器 · 标准型",
  domain: "cloud-demo",
  dedicatedip: "192.0.2.7",
  assignedips: [],
  domainstatus: "Active",
  remark: "生产服务",
  amount: "24.00",
  billingcycle: "monthly",
  nextduedate: 1800000000,
  regdate: 1795000000,
  password: "fixture-only",
  username: "root",
  initiative_renew: 0,
  config_option: [{ key: "CPU 核心", value: "2 核" }],
  custom_field: [],
};
const article = {
  id: 1,
  title: "欢迎使用用户中心",
  content:
    '<p>欢迎使用<strong>统一用户中心</strong>。</p><img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jDbkAAAAASUVORK5CYII=" onerror="window.__xss=1"><script>window.__xss=1</script>',
  push_time: 1795000000,
  public_time: 1795000000,
  description: "服务与购物，一个入口。",
};

export function fixtureState() {
  return { items: [], paid: false, checkouts: [], requests: [], unhandled: [] };
}
const ok = (data) => ({ status: 200, data });
const cloudSections = {
  snapshot: {
    list: [
      {
        id: 71,
        name: "系统快照",
        type: "snap",
        status: 1,
        create_time: 1800000000,
      },
    ],
    disk: [{ id: 61, name: "系统盘", size: 40, type: "system" }],
    support_snap: true,
    support_backup: true,
    host_type: "host",
    snap_num: 3,
    backup_num: 2,
    actions: [
      "createSnap",
      "createBackup",
      "restoreSnap",
      "restoreBackup",
      "deleteSnap",
      "deleteBackup",
    ],
  },
  security_groups: {
    list: [{ id: 81, name: "默认安全组", description: "访问规则" }],
    used: 81,
    protocols: [{ name: "自定义 TCP", value: "tcp", port: "" }],
    host_type: "host",
    actions: [
      "createSecurityGroup",
      "linkSecurityGroup",
      "delSecurityGroup",
      "createSecurityRule",
      "delSecurityRule",
    ],
  },
  setting: {
    iso: 91,
    iso_name: "Debian ISO",
    bootorder: "cdn",
    iso2: [{ id: 91, name: "Debian ISO" }],
    host_type: "host",
    actions: ["mountIso", "unmountIso", "setBootOrder", "exitRescue"],
  },
  nat_acl: {
    list: [{ id: 101, name: "SSH", ext_port: 2200, int_port: 22, protocol: 1 }],
    nat_host_ip: "192.0.2.10",
    actions: ["addNatAcl", "delNatAcl"],
  },
  nat_web: {
    list: [
      { id: 111, domain: "app.example.test", ext_port: 80, int_port: 8080 },
    ],
    nat_host_ip: "192.0.2.10",
    actions: ["addNatWeb", "delNatWeb"],
  },
};
export function fixtureResponse(path, method, body, authenticated, state) {
  state.requests.push({ path, method, body });
  const cart = () => ({
    account: authenticated
      ? {
          username: "测试客户",
          email: "client@example.test",
          phonenumber: "13800138000",
          address: "上海市",
        }
      : null,
    finance: authenticated
      ? { balance: "128.00", credit_enabled: true, credit_balance: "200.00" }
      : null,
    items: state.items,
    currency,
    total: String(state.items.length * 24) + ".00",
    revision: "a".repeat(64),
    raw_count: state.items.length,
    promotion: null,
    gateways: [{ name: "fixture_gateway", title: "扫码支付" }],
    default_gateway: "fixture_gateway",
  });
  if (path === "/bootstrap") return ok(bootstrap(authenticated));
  if (path === "/login" && method === "GET")
    return ok({
      login_email: { captcha: 0 },
      login_phone: { captcha: 0 },
      sms_country: [{ phone_code: "+86", link: "+86(中国)" }],
    });
  if (path === "/register" && method === "GET")
    return ok({
      register_email: { captcha: 0, code: 0 },
      register_phone: { captcha: 0, code: 1 },
      custom_fields: [],
      system_fields: [],
      sms_country: [],
    });
  if (path === "/pwreset" && method === "GET")
    return ok({
      pwreset_email: { captcha: 0 },
      pwreset_phone: { captcha: 0 },
      sms_country: [],
    });
  if (path === "/login" && method === "POST")
    return { ...ok({}), jwt: "fixture.session.token" };
  if (path === "/logout") return ok({});
  if (path === "/commerce/catalog")
    return ok({
      categories: [
        {
          id: 1,
          name: "云计算",
          groups: [
            {
              id: 1,
              name: "云服务器",
              headline: "弹性云服务器",
              tagline: "稳定算力，按需配置",
              products: [
                {
                  id: 1,
                  name: "云服务器 · 标准型",
                  description: "<p>2 核心 / 4GB 内存<br>稳定可靠的云上算力</p>",
                  price: "24.00",
                  original_price: "30.00",
                  trial: { price: "2.00", duration: 3, unit: "day" },
                  billingcycle: "monthly",
                  billingcycle_label: "月",
                  stock_control: true,
                  stock: 20,
                },
              ].flatMap((product) => [
                product,
                ...[
                  "云服务器 · 进阶型",
                  "云服务器 · 商务型",
                  "云服务器 · 高性能型",
                ].map((name, index) => ({ ...product, id: index + 2, name })),
              ]),
            },
          ],
        },
      ],
      currency,
      checkout_currency: currency,
    });
  if (path === "/commerce/products/1/configuration") return ok(configuration);
  if (path === "/commerce/products/1/quote")
    return ok({
      currency,
      billingcycle: "monthly",
      quantity: body.qty,
      total: "24.00",
      sale_total: "24.00",
      setup_fee: "0.00",
      details: {
        product_price: "16.00",
        product_setup_fee: "0.00",
        child: [
          {
            option_name: "CPU 核心",
            suboption_name: "2 核",
            suboption_price: "8.00",
            suboption_setup_fee: "0.00",
          },
        ],
      },
    });
  if (path === "/commerce/cart/items" && method === "POST") {
    state.items = [
      {
        position: 0,
        productid: 1,
        productsname: "云服务器 · 标准型",
        qty: 1,
        allow_qty: 1,
        billingcycle: "monthly",
        billingcycle_desc: "月付",
        pricing: "24.00",
        setup_pricing: "0.00",
        host: "cloud-demo",
        configuration: [
          { label: "CPU 核心", value: "2 核" },
          { label: "内存", value: "4 GB" },
        ],
      },
    ];
    return ok({});
  }
  if (path === "/commerce/cart" && method === "GET") return ok(cart());
  if (path === "/commerce/cart/checkout") {
    state.checkouts.push(body);
    state.items = [];
    return ok({ invoiceid: 91 });
  }
  if (path === "/commerce/invoices/91")
    return ok({
      currency,
      credit: "128.00",
      detail: {
        id: 91,
        status: state.paid ? "Paid" : "Unpaid",
        total: "24.00",
        payment: "fixture_gateway",
        credit: "0.00",
      },
      invoice_items: [{ description: "云服务器 · 标准型", amount: "24.00" }],
      gateway_list: [{ name: "fixture_gateway", title: "扫码支付" }],
    });
  if (path === "/commerce/invoices/91/payment")
    return ok({
      invoiceid: 91,
      payment: "fixture_gateway",
      total: "24.00",
      credit: "128.00",
      gateway_list: [{ name: "fixture_gateway", title: "扫码支付" }],
      ...(body.prepare_only
        ? {}
        : {
            intent: {
              type: "document",
              document:
                '<p>隔离支付文档</p><script>try{parent.__paymentEscape=1}catch(e){};try{parent.sessionStorage.getItem("zjmf.client.bearer")}catch(e){document.body.dataset.isolated="true"}</script>',
            },
          }),
    });
  if (path === "/commerce/invoices/91/status")
    return ok({
      state: state.paid ? "paid" : "pending",
      invoice_id: 91,
      host_ids: state.paid ? [1] : [],
    });
  if (
    path === "/commerce/invoices/91/balance" ||
    path === "/commerce/invoices/91/credit"
  ) {
    state.paid = true;
    return ok({});
  }
  if (path === "/dashboard")
    return ok({
      account: {
        id: 7,
        username: "测试客户",
        created_at: 1795000000,
        masked_account: "cl***@example.test",
        group_name: "标准客户",
        avatar: "",
      },
      security: {
        verified: true,
        email_bound: true,
        phone_bound: false,
        password_set: true,
      },
      groups: [{ id: 1, name: "云服务器", count: 4 }],
      resources: [host],
      activity: { created7: 1, created30: 4, payments30: "128.00" },
      finance: { monthly_total: "72.00" },
      hosts: [
        { status: "Active", total: 3 },
        { status: "Pending", total: 1 },
      ],
      tickets: 2,
      unpaid: { total: 1, amount: "24.00" },
      balance: "128.00",
      currency,
      unread: { total: 2, types: [] },
    });
  if (path === "/hosts")
    return ok({ host: [host], total: 1, domainstatus: { Active: "使用中" } });
  if (path === "/hosts/1") return ok({ host });
  if (path === "/hosts/1/presentation")
    return ok({
      host,
      presentation: {
        kind: "dcimcloud",
        label: "云服务器",
        module_candidate: true,
        downloads: false,
        usage: true,
        addons: true,
        nat: false,
        actions: {
          renew: true,
          upgrade_configuration: true,
          upgrade_product: false,
          cancel: true,
          auto_renew: true,
          transfer: true,
        },
        main: [],
      },
    });
  if (path === "/hosts/1/panel")
    return ok({
      controls: [
        { type: "default", function: "on", name: "开机" },
        { type: "default", function: "reboot", name: "重启" },
      ],
      console: [],
      areas: Object.keys(cloudSections).map((key) => ({
        key,
        name: {
          snapshot: "快照 / 备份",
          security_groups: "安全组",
          setting: "启动与 ISO",
          nat_acl: "NAT 转发",
          nat_web: "共享建站",
        }[key],
        renderer: "cloud",
      })),
      charts: [],
      chart_available: false,
      power: true,
      main: [],
    });
  if (path === "/hosts/1/module/status")
    return ok({ status: "on", des: "运行正常" });
  if (path === "/host/categories")
    return ok({
      categories: [{ id: 1, cate_id: 1, name: "云服务器" }],
      current_category: 0,
    });
  if (path === "/hosts/1/module")
    return ok([
      { type: "default", function: "on", name: "开机" },
      { type: "default", function: "reboot", name: "重启" },
      ...Object.keys(cloudSections).map((key) => ({
        type: "custom",
        function: key,
        name: key,
      })),
    ]);
  if (path.startsWith("/hosts/1/cloud/actions/") && method === "POST")
    return { ...ok({}), msg: "操作已提交" };
  if (path === "/hosts/1/cloud/security-groups/81/rules")
    return ok({
      list: [
        {
          id: 82,
          protocol: "tcp",
          port: "22",
          ip: "192.0.2.0/24",
          direction: "in",
          action: "accept",
          priority: 100,
          description: "SSH",
        },
      ],
    });
  if (path.startsWith("/hosts/1/cloud/") && method === "GET") {
    const section = path.split("/").pop();
    if (cloudSections[section])
      return ok({
        ...cloudSections[section],
        sections: Object.keys(cloudSections),
      });
  }
  if (path === "/hosts/1/renew")
    return ok({
      host,
      cycle: [
        {
          billingcycle: "monthly",
          billingcycle_zh: "月付",
          amount: "24.00",
          saleproducts: "0.00",
        },
      ],
    });
  if (path === "/hosts/1/cancel") return ok({ cancel: {} });
  if (path === "/hosts/1/actions/upgradeconfig")
    return ok({ host: [], pid: 1, currency });
  if (path === "/hosts/renew/batch")
    return ok({
      hosts: [
        {
          id: 1,
          name: host.product_name,
          dedicatedip: host.dedicatedip,
          amount: "24.00",
          saleproducts: "0.00",
          billingcycle: "monthly",
          nextduedate: 1800000000,
          nextduedate_renew: 1802592000,
          allow_billingcycle: [
            {
              billingcycle: "monthly",
              billingcycle_zh: "月付",
              amount: "24.00",
              saleproducts: "0.00",
            },
          ],
        },
      ],
      total: "24.00",
      totalsale: "0.00",
      currency,
    });
  if (path === "/hosts/1/addons")
    return ok({
      host_id: 1,
      currency,
      packets: [],
      usage: { limit: 100, used: 24, packets: [] },
      reinstall: {
        available: false,
        price: null,
        allowed: true,
        used: 1,
        maximum: 3,
        message: "本周剩余重装次数2次",
      },
    });
  if (path === "/hosts/1/ssl")
    return ok({
      host: {
        id: 1,
        name: "SSL证书",
        status: "Active",
        domain: "example.test",
        invoice_id: 91,
      },
      order: { domainNames: "example.test", used_domainNames: "example.test" },
      product: { brand_type: "DV" },
      downloadable: false,
      countries: [],
    });
  if (path === "/hosts/1/module/custom")
    return ok({
      document: "<!doctype html><html><body><p>模块只读内容</p></body></html>",
      read_only: true,
      notice: "此模块仅可隔离只读预览",
    });
  if (path === "/hosts/1/billing") return ok({ list: [], total: 0, currency });
  if (path === "/hosts/1/reinstall/options")
    return ok({
      os: [{ os_id: 1, name: "Debian 12", group_name: "Linux" }],
      dedicated: false,
    });
  if (path === "/hosts/1/reinstall/status")
    return ok({
      task: { status: "finished", progress: 100 },
      pending: false,
      can_cancel: false,
      can_resume: false,
    });
  if (path === "/transfers")
    return ok({ list: [], total: 0, page: 1, limit: 20 });
  if (path === "/hosts/1/module/reinstall")
    return ok({
      os: [{ os_id: 1, name: "Debian 12", group_name: "Linux" }],
      os_group: [],
    });
  if (path === "/hosts/1/logs")
    return ok({
      list: [
        {
          id: 1,
          description: "产品已开通",
          create_time: 1795000000,
          ipaddr: "192.0.2.7",
        },
      ],
      count: 1,
    });
  if (path === "/hosts/1/downloads") return ok({ download: [] });
  if (path === "/invoices")
    return ok({
      list: [
        {
          id: 91,
          invoice_num: "91",
          total: "24.00",
          type: "product",
          status: "Unpaid",
          create_time: 1795000000,
          due_time: 1800000000,
        },
      ],
      total: 1,
      currency,
    });
  if (path === "/funds")
    return ok({
      allow_recharge: 1,
      credit: "128.00",
      addfunds_minimum: "1.00",
      addfunds_maximum: "1000.00",
      addfunds_maximum_balance: "10000.00",
      gateways: [{ name: "fixture_gateway", title: "扫码支付" }],
      currency,
    });
  if (path.startsWith("/transactions/"))
    return ok({ accounts: [], total: 0, currency });
  if (path === "/credit-limit")
    return ok({ user: { is_open_credit_limit: 0 }, currency });
  if (path === "/vouchers") return ok({ voucher: [], total: 0 });
  if (path === "/contracts") return ok({ lists: [], total: 0, bases: [] });
  if (path === "/contracts/1")
    return ok({
      contract: { name: "服务合同", content_html: "<p>服务条款</p>" },
      party: { username: "测试客户" },
      party_b: { institutions: "测试站点" },
      id: 1,
    });
  if (path === "/tickets/page")
    return ok({
      department: [{ id: 1, name: "技术支持", custom_fields: [] }],
      host: [host],
      priority: ["high", "medium", "low"],
    });
  if (path === "/tickets" && method === "GET")
    return ok({
      list: [
        {
          id: 1,
          tid: "T1001",
          title: "请协助检查网络",
          status: 1,
          status_label: "待处理",
          department_name: "技术支持",
          last_reply_time: 1795000000,
          create_time: 1795000000,
        },
      ],
      total: 1,
    });
  if (path === "/tickets/1")
    return ok({
      ticket: {
        id: 1,
        tid: "T1001",
        title: "请协助检查网络",
        status: 1,
        status_label: "待处理",
        content: "<p>网络测试</p>",
        attachments: [],
        create_time: 1795000000,
        department_name: "技术支持",
      },
      replies: [],
    });
  if (path === "/profile")
    return ok({
      user: {
        username: "测试客户",
        email: "client@example.test",
        phonenumber: "13800000000",
        sex: 0,
      },
      customs: [],
      gateways: [],
    });
  if (path === "/contacts")
    return ok({
      contact_list: [],
      permissions: permissions.map((name) => ({ name, name_zh: name })),
    });
  if (path === "/security")
    return ok({
      email: "client@example.test",
      phone: "13800000000",
      phone_code: "86",
      has_password: true,
      can_change_password: true,
      second_verify: 0,
      allow_second_verify: true,
      channels: ["email", "phone"],
      password_captcha: 0,
      email_remind: 1,
      sms_remind: 0,
    });
  if (path === "/security/second-verification")
    return ok({
      allow_type: [
        { name: "email", name_zh: "邮箱", account: "client@example.test" },
      ],
    });
  if (path === "/oauth-bindings") return ok([]);
  if (path === "/security/resource-api")
    return ok({
      available: false,
      eligible: false,
      requirements: { phone: false, realname: false },
      client: { api_open: 0 },
      dates: [],
      form_api: [],
      free_products: [],
    });
  if (path === "/real_name_auth")
    return ok({ message: { status: 0 }, method: [], default: "", upload: 0 });
  if (path === "/affiliates") return ok({ id: 0, commission: [] });
  if (path.startsWith("/affiliates/")) return ok({ record: [], total: 0 });
  if (path === "/messages")
    return ok({
      list: [
        {
          id: 1,
          title: "服务已开通",
          content: "您的产品已开通",
          type: 2,
          create_time: 1795000000,
          read_time: 0,
        },
      ],
      total: 1,
      unread: { total: 1, types: [] },
    });
  if (path.startsWith("/log/"))
    return ok({
      log: [
        {
          id: 1,
          description: "<img src=x onerror=alert(1)>",
          ip: "192.0.2.7",
          create_time: 1795000000,
        },
      ],
      total: 1,
    });
  if (path === "/public/news" || path === "/public/knowledgebase")
    return ok({
      list: [article],
      total: 1,
      categories: [{ id: 1, name: "使用指南" }],
    });
  if (path === "/public/news/1" || path === "/public/knowledgebase/1")
    return ok(article);
  if (path === "/public/downloads")
    return ok({
      list: [
        {
          id: 1,
          title: "使用手册",
          description: "产品使用说明",
          downloads: 3,
          clientsonly: 0,
          productdownload: 0,
        },
      ],
      total: 1,
      categories: [{ id: 1, name: "文档", file_count: 1 }],
    });
  state.unhandled.push(`${method} ${path}`);
  return { status: 500, msg: `Unhandled browser fixture: ${method} ${path}` };
}
