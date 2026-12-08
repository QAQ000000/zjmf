export default function (module, exports, requireModule) {
  const o = (requireModule("99af"), requireModule("4160"), requireModule("c975"), requireModule("d81d"), requireModule("2532"), requireModule("466d"), requireModule("159b"), requireModule("96cf"), requireModule("1da1"));
  requireModule("caad"); requireModule("b0c0"); requireModule("ac1f"); requireModule("1276"); requireModule("019f3");
  const l = requireModule("7ded"), globalSearchRequest = requireModule("a27e");
  const menu = requireModule("admin-menu");
  exports.create = () => ({
      data: function () {
        return {
          options: [],
          topSearch: "",
          searchKeyword: "",
          searchGroups: {},
          searchCallback: null,
          searchRequestId: 0,
          searchPageRequestId: 0,
          searchPageRequests: {},
          searchPageLoading: {},
          mrNone: document.body.clientWidth < 1666,
          menuList: [],
          user: "",
          subActiveId: "",
          createdActive: "",
          activeIndex: "",
          common: null,
          screenWidth: document.body.clientWidth,
          isPhoneNav: !1,
          isCollapse: !1,
          isShowPhoneNav: !1,
          timeout: null,
          path: null,
          showCountryImg: requireModule("b91d"),
          langList: [],
          zjmf_lang_type: "",
          lang_file: requireModule("e02a")
        };
      },
      computed: {
        tempCommon: function () {
          return this.$store.state.common;
        },
        tempUser: function () {
          return this.$store.state.managerInfo;
        }
      },
      watch: {
        tempCommon: function (t) {
          this.common = t;
        },
        tempUser: function (t) {
          this.user = t;
        },
        screenWidth: {
          handler: function (t, e) {
            t >= 1298 ? this.isPhoneNav = !1 : (this.isPhoneNav = !0, this.isShowPhoneNav = !1), this.mrNone = !(t > 1666), t < 1620 && "US" == this.zjmf_lang_type && (this.isPhoneNav = !0);
          },
          immediate: !0,
          deep: !0
        },
        $route: function (t) {
          if (this.activateMenu(this.menuList, t.path)) return;
          var e = this;
          (this.menuList || []).forEach(function (a) {
            "homePage" === t.name && e.$set(a, "active", !1), e.setAsideMenu(a, t);
          });
        }
      },
      methods: {
        ...menu.methods,
        setAsideMenu: function (t, e) {
          "/customer-list" === t.url && 1 === e.fullPath.indexOf("customer") && "/customer-product" !== e.fullPath && "/customer-custom" !== e.fullPath && "/customer-cancelreq" !== e.fullPath && "/new-customer" !== e.fullPath && "/customer-withdrawal" !== e.fullPath && "/customer-level" !== e.fullPath && "/customer-group" !== e.fullPath && this.navHandleClick(t, "page"), 1 === t.name.indexOf("Support") && 1 === e.fullPath.indexOf("ticket") && this.navHandleClick(t, "page"), "/business-statement" !== t.url || 1 !== e.fullPath.indexOf("business-statement") && 1 !== e.fullPath.indexOf("bill-management") && 1 !== e.fullPath.indexOf("customer-withdrawal") && 1 !== e.fullPath.indexOf("invoice-audit") && 1 !== e.fullPath.indexOf("contracts_audit") || this.navHandleClick(t, "page"), "/support-ticket" === t.url && 1 === e.fullPath.indexOf("support-ticket") && this.navHandleClick(t, "page"), "/general-settings/general" !== t.url || 1 !== e.fullPath.indexOf("sms-log") && 1 !== e.fullPath.indexOf("station-letter-log") && 1 !== e.fullPath.indexOf("api-log") && 1 !== e.fullPath.indexOf("system-log") && 1 !== e.fullPath.indexOf("system-admin-log") && 1 !== e.fullPath.indexOf("automatic-task-log") || this.navHandleClick(t, "page"), "/order-list" !== t.url || 1 !== e.fullPath.indexOf("customer-product") && 1 !== e.fullPath.indexOf("renewal-order") && 1 !== e.fullPath.indexOf("order-list") && 1 !== e.fullPath.indexOf("dcim-traffic-log") && 1 !== e.fullPath.indexOf("customer-cancelreq") || this.navHandleClick(t, "page"), "/timing-results" !== t.url || 1 !== e.fullPath.indexOf("statistics-taskQueue") && 1 !== e.fullPath.indexOf("revenue-ranking") || this.navHandleClick(t, "page"), "/zjmf-api" !== t.url || 1 !== e.fullPath.indexOf("resourcePool-taskQueue") && 1 !== e.fullPath.indexOf("configure-edit") && 1 !== e.fullPath.indexOf("commodity-product") && 1 !== e.fullPath.indexOf("commodity-taskQueue") && 1 !== e.fullPath.indexOf("munual-resource") && 1 !== e.fullPath.indexOf("supplier-order-list") && 1 !== e.fullPath.indexOf("task-queue") || this.navHandleClick(t, "page");
        },
        phoneClick: function (t) {
          2041 === t.id ? location.href = t.url + "?languagesys=" + this.zjmf_lang_type : 1905 !== t.id && 1906 !== t.id && 1907 !== t.id || (location.href = t.url);
        },
        linkClick: function (t, e, a) {
          t && t.id ? (this.navHandleClick(t, e, !0, a), t.active = !0) : (this.navHandleClick(e, t, !0, a), e.active = !0);
        },
        handleSelect: function (t) {
          if (t.searchControls) {
            this.topSearch = this.searchKeyword;
            this.loadSearchPage(t.searchControls, t.next_page || t.prev_page);
            return;
          }
          if (t.groupname || t.type === "notFound") {
            this.topSearch = this.searchKeyword;
            return;
          }
          t.groupname || "notFound" !== t.type && (this.$route.fullPath !== t.url.match(/#(\S*)/)[1] ? t.url && this.$router.push({
            path: t.url.split("#")[1]
          }) : this.$message.success(this.$lang.this_page_tips_text));
        },
        searchSuggestions: function () {
          var self = this, rows = [];
          ["Client", "Products", "Tickets", "Invoice", "Customfields"].forEach(function (category) {
            var group = self.searchGroups[category];
            if (!group || !group.list.length && !group.prev_page && !group.next_page) return;
            rows.push({groupname: group.name});
            rows = rows.concat(group.list);
            if (group.prev_page || group.next_page) rows.push({
              searchControls: category, prev_page: group.prev_page, next_page: group.next_page
            });
          });
          return rows.length ? rows : [{values1: this.$lang.no_relevant_data_could_be_found, type: "notFound"}];
        },
        querySearchAsync: function (value, callback) {
          var self = this, keyword = String(value || "").trim(), requestId = ++this.searchRequestId;
          this.searchKeyword = keyword;
          this.searchGroups = {};
          this.searchPageLoading = {};
          this.searchPageRequests = {};
          this.searchCallback = callback;
          callback([]);
          if (!keyword) return Promise.resolve();
          var current = function () {
            return self.searchRequestId === requestId && String(self.topSearch || "").trim() === keyword;
          };
          return globalSearchRequest.a({url: "searchlist", method: "get", params: {value: keyword}}).then(function (response) {
            if (!current()) return;
            var payload = response.data;
            if (payload.status !== 200) throw new Error(payload.msg || self.$lang.request_failed);
            self.searchGroups = payload.data[0];
            callback(self.searchSuggestions());
          }).catch(function (error) {
            if (!current()) return;
            callback([]);
            self.$message.error(error.message || self.$lang.request_failed);
          });
        },
        loadSearchPage: function (category, page) {
          var self = this, group = this.searchGroups[category], keyword = this.searchKeyword;
          if (!group || this.searchPageLoading[category] || ![group.prev_page, group.next_page].includes(page) || !page) return Promise.resolve();
          var requestId = this.searchRequestId, pageRequestId = ++this.searchPageRequestId;
          var current = function () {
            return self.searchRequestId === requestId && self.searchPageRequests[category] === pageRequestId &&
              String(self.topSearch || "").trim() === keyword;
          };
          this.$set(this.searchPageRequests, category, pageRequestId);
          this.$set(this.searchPageLoading, category, true);
          return globalSearchRequest.a({url: "searchlist", method: "get", params: {value: keyword, category: category, page: page}}).then(function (response) {
            if (!current()) return;
            var payload = response.data;
            if (payload.status !== 200) throw new Error(payload.msg || self.$lang.request_failed);
            self.$set(self.searchGroups, category, payload.data[0][category]);
            self.searchCallback(self.searchSuggestions());
          }).catch(function (error) {
            if (current()) self.$message.error(error.message || self.$lang.request_failed);
          }).finally(function () {
            if (current()) self.$set(self.searchPageLoading, category, false);
          });
        },
        goHome: function () {
          this.$router.push({
            name: "homePage"
          });
        },
        resize: function () {
          this.screenWidth = document.body.clientWidth;
        },
        handleCommand: function (t) {
          "logout" === t ? this.logout() : "editPerson" === t && this.$router.push({
            name: "EditPerson"
          });
        },
        logout: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["h"])();
                case 2:
                  a = e.sent, t.$router.push({
                    name: "login",
                    params: {
                      islogout: !0
                    }
                  }), 200 !== a.status && t.$message.error(a.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        showPhoneMenu: function () {
          this.isShowPhoneNav = !this.isShowPhoneNav;
        },
        toHome: function () {
          this.$router.push("/").catch(function (t) {
            return t;
          }), (this.menuList || []).forEach(function (t) {
            t.active = !1;
          }), localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify([])), this.$store.dispatch("addsubMenu", []), localStorage.setItem("showAside", !1), this.$store.dispatch("addshowAside", !0), this.$store.dispatch("addshowAside", !1);
        },
        handleClickMask: function () {
          this.isShowPhoneNav = !1;
        },
        navHandleClick: function (t, e) {
          var a = arguments.length > 2 && void 0 !== arguments[2] && arguments[2],
            i = arguments.length > 3 ? arguments[3] : void 0;
          2041 !== t.id ? 1905 !== t.id && 1906 !== t.id && 1907 !== t.id ? 6 !== t.id && 1897 !== t.id && 1895 !== t.id && 1904 !== t.id && (t.active = !1, (this.menuList || []).forEach(function (e) {
            a && i.id === e.id ? (e.active = !0, t.active = !0) : e.id === t.id ? e.active = !0 : e.active = !1, 6 !== e.id && 1897 !== e.id && 1895 !== e.id && 1904 !== e.id || e.list.forEach(function (t) {
              t.active = !1;
            });
          }), this.menuList.length && localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify(t.list)), localStorage.setItem("showAside", !0), "page" === e && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0)), e && 0 === e.button && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0))) : location.href = t.url : location.href = t.url + "?languagesys=" + this.zjmf_lang_type;
        },
        setActiveNav: function () {
          if (this.activateMenu(this.menuList)) return;
          var t = this,
            e = this.activeMenus(localStorage.getItem("menuList") ? JSON.parse(localStorage.getItem("menuList")) : []);
          this.mapMenu(e), this.subActiveId = "", this.createdActive = "", e.forEach(function (e) {
            e.url.includes(t.$route.path) && 6 !== e.id && 1897 !== e.id ? e.list && (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : e.list && e.list.forEach(function (a) {
              a.url.includes(t.$route.path) ? e.list && 6 !== e.id && 1897 !== e.id ? (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : 6 !== e.id && 1897 !== e.id || (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id) : a.list && a.list.forEach(function (i) {
                i.url.includes(t.$route.path) && a.list && (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id);
              });
            });
          });
        },
        mapMenu: function (t) {
          var e = this;
          t.forEach(function (t) {
            t.list && (t.list.forEach(function (e) {
              t.url = t.url + "," + e.url;
            }), e.mapMenu(t.list));
          });
        },
        countryChange: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var i, s, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return localStorage.setItem("zjmf_lang_country_imgUrl", t.country_imgUrl), localStorage.setItem("zjmf_lang_type", t.display_flag), localStorage.setItem("zjmf_lang_file_name", t.file_name), a.next = 5, Object(l["d"])({
                    languagesys: t.display_flag
                  });
                case 5:
                  i = a.sent, s = i.data, 200 == s.status ? (n = e.$route, e.menuList = e.activeMenus(s.data), e.menuList.forEach(function (item) {
                    var previous = (JSON.parse(localStorage.getItem("menuList")) || []).find(function (cached) { return cached.id === item.id; });
                    item.active = previous ? previous.active : false;
                  }), localStorage.setItem("menuList", JSON.stringify(e.menuList)), e.getActiveNav(e.menuList, n.path, e.menuList), location.reload()) : e.$message.error(s.msg);
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getActiveNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e ? i.getFNav(i.menuList, a.url, i.menuList) : i.getActiveNav(t.list, e, t);
          });
        },
        getFNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e && void 0 === t.active ? localStorage.setItem("activeNav", JSON.stringify(a.list)) : i.getFNav(t.list, e, t);
          });
        }
      },
      created() {
        this.zjmf_lang_type = localStorage.getItem("zjmf_lang_type");
        this.langList = menu.read("zjmf_cw_lang_obj");
        this.menuList = this.activeMenus(menu.read("menuList"));
        this.setActiveNav();
        const flag = localStorage.getItem("zjmf_lang_country_imgUrl");
        if (!this.$valIsNull(flag)) this.showCountryImg = flag;
        if (this.screenWidth < 1620 && this.zjmf_lang_type === "US") this.isPhoneNav = true;
        this.refreshResourcesMenu();
      },
      updated: function () {
        this.$route.path !== this.path && this.isShowPhoneNav && (this.path = this.$route.path, this.isShowPhoneNav = !1), this.path = this.$route.path;
      },
      mounted() {
        this.user = this.$store.state.managerInfo || menu.read("userInfo", null);
        this.common = this.$store.state.common || menu.read("common", null);
        this.activateMenu(this.menuList);
        this.path = this.$route.path;
        window.addEventListener("resize", this.resize);
      },
      beforeDestroy() { window.removeEventListener("resize", this.resize); }
  });
}
