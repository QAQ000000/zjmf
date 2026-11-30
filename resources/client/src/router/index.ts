import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import AppLayout from "@/layouts/AppLayout.vue";
import NotFoundPage from "@/pages/NotFoundPage.vue";

export const router = createRouter({
  history: createWebHistory("/client/"),
  scrollBehavior(to, from, savedPosition) {
    return savedPosition ?? (to.path === from.path ? undefined : { top: 0 });
  },
  routes: [
    {
      path: "/login",
      name: "login",
      component: () => import("@/pages/auth/LoginPage.vue"),
      meta: { guest: true, title: "登录" },
    },
    {
      path: "/register",
      name: "register",
      component: () => import("@/pages/auth/RegisterPage.vue"),
      meta: { guest: true, title: "注册" },
    },
    {
      path: "/password/reset",
      name: "password-reset",
      component: () => import("@/pages/auth/ResetPasswordPage.vue"),
      meta: { guest: true, title: "找回密码" },
    },
    {
      path: "/auth/callback",
      name: "oauth-callback",
      component: () => import("@/pages/auth/OauthCallbackPage.vue"),
      meta: { title: "第三方账号验证" },
    },
    {
      path: "/",
      component: AppLayout,
      children: [
        { path: "", redirect: "/catalog" },
        {
          path: "dashboard",
          component: () => import("@/pages/DashboardPage.vue"),
          meta: { auth: true, title: "用户中心" },
        },
        {
          path: "catalog",
          component: () => import("@/pages/commerce/CatalogPage.vue"),
          meta: { title: "选购产品" },
        },
        {
          path: "catalog/:id/configure",
          component: () => import("@/pages/commerce/ConfigurationPage.vue"),
          meta: { title: "配置产品" },
        },
        {
          path: "cart",
          component: () => import("@/pages/commerce/CartPage.vue"),
          meta: { title: "购物车" },
        },
        {
          path: "checkout/complete",
          component: () => import("@/pages/commerce/CheckoutCompletePage.vue"),
          meta: { auth: true, title: "订购结果" },
        },
        {
          path: "payment/:invoiceId",
          component: () => import("@/pages/commerce/PaymentPage.vue"),
          meta: { auth: true, permission: "invoices", title: "账单支付" },
        },
        {
          path: "billing/:invoiceId",
          component: () => import("@/pages/commerce/PaymentPage.vue"),
          meta: { auth: true, permission: "invoices", title: "账单详情" },
        },
        {
          path: "services",
          component: () => import("@/pages/services/ServiceListPage.vue"),
          meta: { auth: true, permission: "products", title: "产品 / 服务" },
        },
        {
          path: "services/renew/batch",
          component: () => import("@/pages/services/BatchRenewPage.vue"),
          meta: { auth: true, permission: "products", title: "批量续费" },
        },
        {
          path: "services/:id/charts",
          component: () => import("@/pages/services/ServiceChartsPage.vue"),
          meta: { auth: true, permission: "products", title: "资源监控" },
        },
        {
          path: "services/:id/addons",
          component: () => import("@/pages/services/AddOnsPage.vue"),
          meta: { auth: true, permission: "products", title: "服务增值与流量" },
        },
        {
          path: "services/:id/cloud",
          component: () => import("@/pages/services/CloudPanelPage.vue"),
          meta: { auth: true, permission: "products", title: "云主机管理" },
        },
        {
          path: "services/:id/ssl",
          component: () => import("@/pages/services/SslPage.vue"),
          meta: { auth: true, permission: "products", title: "SSL 证书" },
        },
        {
          path: "services/:id/module/:key",
          component: () => import("@/pages/services/CustomPanelPage.vue"),
          meta: { auth: true, permission: "products", title: "模块扩展区域" },
        },
        {
          path: "services/:id/:lifecycle(billing|reinstall-status)",
          component: () => import("@/pages/services/ServiceLifecyclePage.vue"),
          meta: {
            auth: true,
            permission: "products",
            title: "服务账务与重装状态",
          },
        },
        {
          path: "services/:id",
          component: () => import("@/pages/services/ServiceDetailPage.vue"),
          meta: { auth: true, permission: "products", title: "服务详情" },
        },
        {
          path: "services/:id/renew",
          component: () => import("@/pages/services/RenewPage.vue"),
          meta: { auth: true, permission: "orders", title: "产品续费" },
        },
        {
          path: "services/:id/upgrade",
          component: () => import("@/pages/services/UpgradePage.vue"),
          meta: { auth: true, permission: "orders", title: "产品升降级" },
        },
        {
          path: "services/:id/cancel",
          component: () => import("@/pages/services/CancelPage.vue"),
          meta: { auth: true, permission: "orders", title: "申请取消" },
        },
        {
          path: "services/:id/:operation(reinstall|password|logs|downloads)",
          component: () => import("@/pages/services/ServiceOperationPage.vue"),
          meta: { auth: true, permission: "products", title: "服务管理" },
        },
        {
          path: "transfers",
          component: () => import("@/pages/services/TransfersPage.vue"),
          meta: { auth: true, permission: "manageproducts", title: "产品转移" },
        },
        {
          path: "billing",
          component: () => import("@/pages/finance/InvoiceListPage.vue"),
          meta: { auth: true, permission: "invoices", title: "账单管理" },
        },
        {
          path: "balance/add",
          component: () => import("@/pages/finance/AddFundsPage.vue"),
          meta: { auth: true, permission: "invoices", title: "账户充值" },
        },
        {
          path: "transactions",
          component: () => import("@/pages/finance/TransactionsPage.vue"),
          meta: { auth: true, permission: "invoices", title: "交易记录" },
        },
        {
          path: "credit",
          component: () => import("@/pages/finance/CreditPage.vue"),
          meta: { auth: true, permission: "invoices", title: "信用额度" },
        },
        {
          path: "invoices",
          component: () => import("@/pages/finance/TaxInvoicePage.vue"),
          meta: { auth: true, permission: "invoices", title: "税务发票" },
        },
        {
          path: "contracts",
          component: () => import("@/pages/finance/ContractsPage.vue"),
          meta: { auth: true, permission: "profile", title: "电子合同" },
        },
        {
          path: "contracts/:id",
          component: () => import("@/pages/finance/ContractSignPage.vue"),
          meta: { auth: true, permission: "profile", title: "签署合同" },
        },
        {
          path: "tickets",
          component: () => import("@/pages/support/TicketListPage.vue"),
          meta: { auth: true, permission: "tickets", title: "支持工单" },
        },
        {
          path: "tickets/new",
          component: () => import("@/pages/support/TicketCreatePage.vue"),
          meta: { auth: true, permission: "tickets", title: "提交工单" },
        },
        {
          path: "tickets/:id",
          component: () => import("@/pages/support/TicketDetailPage.vue"),
          meta: { auth: true, permission: "tickets", title: "工单详情" },
        },
        {
          path: "profile",
          component: () => import("@/pages/account/ProfilePage.vue"),
          meta: { auth: true, permission: "profile", title: "账号资料" },
        },
        {
          path: "contacts",
          component: () => import("@/pages/account/ContactsPage.vue"),
          meta: { auth: true, permission: "contacts", title: "联系人管理" },
        },
        {
          path: "security",
          component: () => import("@/pages/account/SecurityPage.vue"),
          meta: { auth: true, permission: "profile", title: "账号安全" },
        },
        {
          path: "api",
          component: () => import("@/pages/account/ApiManagementPage.vue"),
          meta: { auth: true, permission: "profile", title: "API 管理" },
        },
        {
          path: "verification",
          component: () => import("@/pages/account/VerificationPage.vue"),
          meta: { auth: true, permission: "profile", title: "实名认证" },
        },
        {
          path: "affiliates",
          component: () => import("@/pages/account/AffiliatePage.vue"),
          meta: { auth: true, permission: "affiliates", title: "推广联盟" },
        },
        {
          path: "messages",
          component: () => import("@/pages/support/MessagesPage.vue"),
          meta: { auth: true, title: "站内消息" },
        },
        {
          path: "logs",
          component: () => import("@/pages/support/LogsPage.vue"),
          meta: { auth: true, title: "操作日志" },
        },
        {
          path: "news",
          component: () => import("@/pages/content/ArticleListPage.vue"),
          meta: { title: "新闻公告", kind: "news" },
        },
        {
          path: "news/:id",
          component: () => import("@/pages/content/ArticlePage.vue"),
          meta: { title: "公告详情", kind: "news" },
        },
        {
          path: "knowledgebase",
          component: () => import("@/pages/content/ArticleListPage.vue"),
          meta: { title: "帮助中心", kind: "knowledgebase" },
        },
        {
          path: "knowledgebase/:id",
          component: () => import("@/pages/content/ArticlePage.vue"),
          meta: { title: "帮助详情", kind: "knowledgebase" },
        },
        {
          path: "downloads",
          component: () => import("@/pages/content/DownloadsPage.vue"),
          meta: { title: "资源下载" },
        },
        {
          path: "forbidden",
          component: () => import("@/pages/ForbiddenPage.vue"),
          meta: { title: "没有访问权限" },
        },
        {
          path: ":pathMatch(.*)*",
          component: NotFoundPage,
          meta: { title: "找不到页面" },
        },
      ],
    },
  ],
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();
  try {
    await auth.initialize();
  } catch {
    /* Public routes keep their retry/error UI when bootstrap is unavailable. */
  }
  if (to.meta.auth && !auth.isAuthenticated)
    return { name: "login", query: { redirect: `/client${to.fullPath}` } };
  if (typeof to.meta.permission === "string" && !auth.can(to.meta.permission))
    return "/forbidden";
  if (to.meta.guest && auth.isAuthenticated) return "/dashboard";
});
router.afterEach((to) => {
  const name = useAuthStore().bootstrap?.site.name;
  document.title = `${String(to.meta.title ?? "用户中心")}${name ? ` · ${name}` : ""}`;
});
