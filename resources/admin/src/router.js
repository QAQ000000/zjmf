// Baseline module a18c in js/app~5a11b65b.94a330a1.js:1:56072
export default function (module, exports, requireModule) {
  "use strict";

  requireModule("d3b7"), requireModule("ac1f"), requireModule("6062"), requireModule("3ca3"), requireModule("466d"), requireModule("5319"), requireModule("ddb0");
  var VueModule = requireModule("2b0e"),
    VueRouterModule = requireModule("8c4f"),
    storeModule = requireModule("4360"),
    adminProfile = requireModule("admin-alert-contact");
  VueModule["default"].use(VueRouterModule["a"]);
  var a = function () {
      return Promise.all([requireModule.e("vendors~Login~987e6011"), requireModule.e("Login~f71cff67")]).then(requireModule.bind(null, "9ed6"));
    },
    r = function () {
      return requireModule.e("Forbidden~f71cff67").then(requireModule.bind(null, "1227"));
    },
    f = function () {
      return requireModule.e("notFound~f71cff67").then(requireModule.bind(null, "75b4"));
    },
    i = function () {
      return requireModule.e("serverError~f71cff67").then(requireModule.bind(null, "7af1"));
    },
    u = function () {
      return Promise.all([requireModule.e("vendors~Class~DCloudProduct~EditConfigurableOption1~Email~PaymentInterface~ProductManagement~Product~647dbc3e"), requireModule.e("EditConfigurableOption1~31ecd969")]).then(requireModule.bind(null, "46fe"));
    },
    s = function () {
      return requireModule.e("EmailLogDetail1~f71cff67").then(requireModule.bind(null, "61ac"));
    },
    l = function () {
      return requireModule.e("BalanceDetails1~f71cff67").then(requireModule.bind(null, "65e9"));
    },
    m = function () {
      return requireModule.e("EmailPreview~3a12634d").then(requireModule.bind(null, "cf6b"));
    },
    p = function () {
      return requireModule.e("SeniorConfig~31ecd969").then(requireModule.bind(null, "b0e2"));
    },
    // @include ./router/load-customer-and-billing.js
    // @include ./router/load-settings-and-resources.js
    routes = [{
      path: "/login",
      name: "login",
      component: a
    }, {
      path: "/forbidden",
      name: "Forbidden",
      component: r
    }, {
      path: "/404",
      name: "404",
      component: f
    }, {
      path: "/500",
      name: "500",
      component: i
    }, {
      path: "/edit-configurable-option1",
      name: "editConfigurableOption1",
      component: u
    }, {
      path: "/email-log-detail1",
      name: "emailLogDetail1",
      component: s
    }, {
      path: "/balance-details1",
      name: "balanceDetails1",
      component: l
    }, {
      path: "/email-preview",
      name: "EmailPreview",
      component: m
    }, {
      path: "/senior-config",
      name: "SeniorConfig",
      component: p
    }, {
      path: "/system-updata",
      name: "systemUpdata",
      component: dn
    }, {
      path: "/",
      name: "home",
      component: g,
      redirect: "home-page",
      children: [{
        // @include ./router/routes-customers-and-billing.js
        // @include ./router/routes-content-and-settings.js
        // @include ./router/routes-promotion-and-infrastructure.js
        // @include ./router/routes-reports-and-resources.js
    }],
    router = new VueRouterModule["a"]({
      routes: routes
    });
  router.beforeEach(function (e, t, n) {
    if (storeModule["a"].commit("clearToken"), "/login" === e.path) return n();
    var c = window.localStorage.getItem("token"),
      o = window.localStorage.getItem("menuList"),
      a = adminProfile.readProfile(window.localStorage);
    if (!c || !o || !a) return n("/login");
    n();
  }), router.onError(function (e) {
    var t = /Loading chunk (\d)+ failed/g,
      n = e.message.match(t),
      c = router.history.pending.fullPath;
    n && router.replace(c);
  }), exports["a"] = router;
}
