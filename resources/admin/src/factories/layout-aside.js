export default function (module, exports, requireModule) {
  const o = requireModule("1da1"), v = (requireModule("841c"), requireModule("c7cd"), requireModule("51bf"));
  const _ = requireModule("dd77");
  const u = {methods: {activeMenus: requireModule("admin-menu").activeMenus}};
  exports.create = () => ({
      data: function () {
        return {
          notClearArr: ["cli.groupid", "cli.sale_id", "h.domainstatus", "p.id", "h.nextduedate", "c.sale_id", "h.billingcycle", "p.type", "a.status", "c.id", "i.paid_time", "i.status", "c.sale_id", "i.type", "c.sale_id", "o.create_time"],
          loading: !1,
          obj: {},
          activeNav: "",
          showSelect: -1,
          rules: {},
          pageData: {},
          formData: {
            first: "",
            second: {
              ab_name: "ID",
              name: "cli.id",
              type: 1,
              value: "客户id"
            },
            third: ""
          },
          firstOptions: [],
          secondOptions: [],
          thirdOptions: [],
          menuIconUrls: [{
            url: requireModule("59e3")
          }, {
            url: requireModule("596f")
          }, {
            url: requireModule("952b")
          }, {
            url: requireModule("4580")
          }, {
            url: requireModule("386c")
          }, {
            url: requireModule("105c")
          }],
          license_type: 0
        };
      },
      methods: {
        searchBtnSub: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if ("" !== t.formData.first && "" !== t.formData.third) {
                    e.next = 3;
                    break;
                  }
                  return t.$message.warning(t.$lang.please_improve_search_criteria), e.abrupt("return");
                case 3:
                  t.formData.second.ab_name = t.formData.second.ab_name || "ID", s = {
                    page: 1,
                    table: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    type: t.formData.second.type
                  }, "customfields" === (null === (a = t.formData.second) || void 0 === a ? void 0 : a.fixed) && (s.customfields = [], s.customfields[t.formData.second.ab_name] = s.value), t.$store.commit("searchQuery", s), n = {
                    type: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    page: 1,
                    customize: "customfields" === (null === (i = t.formData.second) || void 0 === i ? void 0 : i.fixed) && t.formData.second.ab_name
                  }, t.loading = !0, t.adSearch(s, n);
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        adSearch: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function i() {
            var s, n;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return i.next = 2, Object(_["a"])(a.$qs.stringify(t));
                case 2:
                  s = i.sent, n = s.data, a.loading = !1, a.$store.commit("adSearch", n), a.$store.commit("setAdFlag", !0), "Client" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Client" === a.formData.first && a.$router.push({
                    path: "/customer-list",
                    query: e
                  }).catch(function () {}), "Products" === a.formData.first && 1 === n.data.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Products" === a.formData.first && a.$router.push({
                    path: "/customer-product",
                    query: e
                  }).catch(function () {}), "Tickets" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Tickets" === a.formData.first && a.$router.push({
                    path: "/support-ticket",
                    query: e
                  }).catch(function () {}), "Invoice" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Invoice" === a.formData.first && a.$router.push({
                    path: "/bill-management",
                    query: e
                  }).catch(function () {}), "Orders" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Orders" === a.formData.first && a.$router.push({
                    path: "/order-list",
                    query: e
                  }).catch(function () {}), a.formData = {
                    first: "Client",
                    second: {
                      name: "cli.id",
                      type: 0,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 13:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        firstChange: function () {
          this.formData.second = "", "Client" === this.formData.first ? this.formData.second = this.pageData.data.Client[0] : "Products" === this.formData.first ? this.formData.second = this.pageData.data.Products[0] : "Tickets" === this.formData.first ? this.formData.second = this.pageData.data.Tickets[0] : "Invoice" === this.formData.first ? this.formData.second = this.pageData.data.Invoice[0] : "Orders" === this.formData.first && (this.formData.second = this.pageData.data.Orders[0]);
        },
        secondChange: function () {
          this.notClearArr.includes(this.formData.second.name) && (this.formData.third = "");
        },
        checkMenu: function (t) {
          if (!this.menuList.length) { this.activeNav = ''; return; }
          var e = 0;
          if (this.menuList.forEach(function (a) {
            a.list ? a.list.forEach(function (a) {
              a.url === t && e++;
            }) : a.url === t && e++;
          }), e) this.activeNav = t, localStorage.setItem("navIndex", this.activeNav);else {
            var a = 0;
            JSON.parse(localStorage.getItem("activeNav")).forEach(function (t) {
              t.list ? t.list.forEach(function (t) {
                t.url === localStorage.getItem("navIndex") && a++;
              }) : t.url === localStorage.getItem("navIndex") && a++;
            }), this.activeNav = a ? localStorage.getItem("navIndex") : this.menuList[0].list ? this.menuList[0].list[0].url : this.menuList[0].url;
          }
        },
        getSearchData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, t.$axios.get("tablelist?request_time=".concat(new Date().getTime(), "&languagesys=").concat(localStorage.getItem("zjmf_lang_type")));
                case 2:
                  a = e.sent, i = a.data, t.firstOptions = i.name, t.pageData = i, t.formData = {
                    first: "Client",
                    second: {
                      ab_name: "ID",
                      name: "cli.id",
                      type: 1,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      watch: {
        menuList() { this.checkMenu(this.$route.path); },
        "formData.first": {
          handler: function (t) {
            switch (t) {
              case "Client":
                this.secondOptions = this.pageData.data.Client;
                break;
              case "Products":
                this.secondOptions = this.pageData.data.Products;
                break;
              case "Tickets":
                this.secondOptions = this.pageData.data.Tickets;
                break;
              case "Invoice":
                this.secondOptions = this.pageData.data.Invoice;
                break;
              case "Orders":
                this.secondOptions = this.pageData.data.Orders;
                break;
              default:
                break;
            }
          },
          immediate: !0,
          deep: !0
        },
        "formData.second.name": {
          handler: function (t) {
            "Tickets" === this.formData.first && "c.id" === t ? (this.thirdOptions = this.pageData.search.Ticket_department, this.showSelect = 5) : "Tickets" === this.formData.first && "d.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Tickets" === this.formData.first && "a.status" === t ? (this.thirdOptions = this.pageData.search.Ticket_status, this.showSelect = 5) : "Orders" === this.formData.first && "o.create_time" === t ? (this.thirdOptions = this.pageData.search.Order_time_type, this.showSelect = 1) : "Orders" === this.formData.first && "c.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Client" === this.formData.first && "cli.groupid" === t ? (this.thirdOptions = this.pageData.search.client_group, this.showSelect = 1) : "Client" === this.formData.first && "cli.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 1) : "Products" === this.formData.first && "h.nextduedate" === t ? this.showSelect = 3 : "Products" === this.formData.first && "p.id" === t ? (this.showSelect = 4, this.thirdOptions = this.pageData.search.product_list) : "Products" === this.formData.first && "h.billingcycle" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_billingcycle) : "Products" === this.formData.first && "h.domainstatus" === t ? (this.showSelect = 1, this.thirdOptions = this.pageData.search.product_domainstatus) : "Products" === this.formData.first && "p.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_type) : "Products" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : "Invoice" === this.formData.first && "i.status" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.Invoice_status) : "Invoice" === this.formData.first && "i.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.invoice_type) : "Invoice" === this.formData.first && "i.paid_time" === t ? this.showSelect = 3 : "Invoice" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : this.showSelect = 2;
          },
          immediate: !0,
          deep: !0
        },
        "$route.path": {
          handler: function (t) {
            var e = this;
            setTimeout(function () {
              e.checkMenu(t);
            }, 0);
          }
        }
      },
      computed: {
        menuList: function () {
          var items = this.$store.state.subMenu.length ? this.$store.state.subMenu : void 0 !== localStorage.getItem("activeNav") && "undefined" !== localStorage.getItem("activeNav") ? JSON.parse(localStorage.getItem("activeNav")) : [];
          return u.methods.activeMenus.call(u.methods, items);
        },
        openMenu: function () {
          var t = [];
          for (var e in this.menuList) t.push(e);
          return t;
        }
      },
      created: function () {
        var t = this;
        this.getSearchData(), Object(v["c"])().then(function (e) {
          t.license_type = e.data.data.license_type, sessionStorage.setItem("zjmf_cw_license_type", e.data.data.license_type);
        }), this.checkMenu(this.$route.path);
      }
  });
}
