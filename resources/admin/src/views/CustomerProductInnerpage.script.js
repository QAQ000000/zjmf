// Baseline module 71bc in js/CustomerProductInnerpage~7d49c497.cfb7a669.js:1:105
export default function (module, exports, requireModule) {
  "use strict";

  requireModule("99af"), requireModule("4de4"), requireModule("4160"), requireModule("caad"), requireModule("c975"), requireModule("d81d"), requireModule("b0c0"), requireModule("a9e3"), requireModule("4d63"), requireModule("ac1f"), requireModule("25f0"), requireModule("2532"), requireModule("841c"), requireModule("1276"), requireModule("4c53"), requireModule("159b");
  var r,
    n = requireModule("ade3"),
    s = (requireModule("96cf"), requireModule("1da1")),
    i = requireModule("0aab"),
    o = requireModule("bd52"),
    u = requireModule("1fae"),
    c = requireModule("4e25"),
    d = requireModule("af9c"),
    m = requireModule("6e81"),
    l = requireModule("be12"),
    g = requireModule("f6b0"),
    p = requireModule("7ded"),
    h = requireModule("6770"),
    f = requireModule("6a8e"),
    b = requireModule("7ce2"),
    v = requireModule.n(b),
    w = requireModule("fa7d"),
    request = requireModule("a27e")["a"];
  exports["a"] = {
    inject: ["reload"],
    mixins: [requireModule("admin-host-selector").pageLifecycle],
    components: {
      AdminHostSelector: requireModule("admin-host-selector").default,
      distributionDia: u["a"],
      Reinstall: i["a"],
      Crackpass: o["a"]
    },
    // @include ./customer-product-details/form-state.js
    filters: {
      dcimStatusFilter: function (e) {
        switch (e) {
          case "1":
            return "空闲";
          case "2":
            return "到期";
          case "3":
            return "正常";
          case "4":
            return "故障";
          case "5":
            return "预装";
          case "6":
            return "锁定";
        }
      }
    },
    watch: {
      progress: function (e) {
        this.operationName !== this.$lang.reinstall_the_system && 100 === e && (this.operationStepInfo = "");
      },
      $route: function (e, t) {
        this.stopHostTimers();
      }
    },
    methods: (r = {
      // @include ./customer-product-details/notifications-and-linked-options.js
      // @include ./customer-product-details/task-cancellation-and-allocation.js
      // @include ./customer-product-details/host-data-and-settings.js
      // @include ./customer-product-details/transfer-and-delete.js
      // @include ./customer-product-details/billing.js
      // @include ./customer-product-details/power-console-and-status.js
      // @include ./customer-product-details/provisioning-and-recovery.js
      // @include ./customer-product-details/dcim-allocation-and-power.js
      // @include ./customer-product-details/support-tickets.js
      // @include ./customer-product-details/cloud-rescue-and-module-actions.js
    // @include ./customer-product-details/driver-operations.js
    // @include ./customer-product-details/message-and-email.js
    // @include ./customer-product-details/product-and-billing-options.js
    }), r),
    async created() {
      this.uncertifi = sessionStorage.getItem("uncertifi");
      try {
        await this.getData();
        if (this.hostTaskActive()) await Promise.all([this.getProductsList(), this.getPromo(), this.getGetways()]);
      } catch (error) {
        if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
      }
    }
  };
}
