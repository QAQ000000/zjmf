// Baseline module 8a83 in js/SupportTicket~31ecd969.f697f0e6.js:1:638
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("dd77"),
    o = a("af9c"),
    c = a("a200"),
    l = a("7ce2"),
    u = a.n(l),
    d = {
      metaInfo: {
        title: window.zjmf_cw_lang.work_order_list
      },
      inject: ["reload"],
      data: function () {
        return {
          haveNew: !1,
          musicTimer: void 0,
          timer: void 0,
          searchWarpper: !1,
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          mergeLoading: !1,
          closeLoading: !1,
          deleteLoading: !1,
          timeWidth: window.document.body.clientWidth > 768 ? "200px" : "100px",
          activeName: "pending",
          search: {
            tid: void 0,
            email: void 0,
            content: void 0,
            priority: void 0,
            dptid: void 0,
            uid: void 0,
            status: void 0,
            orderby: "last_reply_time",
            sorting: "desc",
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1
          },
          total: 0,
          deptOptions: [],
          customerOptions: [],
          statusOptions: [],
          statusCustomOptions: [{
            title: this.$lang.pending,
            id: "1"
          }, {
            title: this.$lang.replied_tags,
            id: "2"
          }, {
            title: this.$lang.waiting,
            id: "5"
          }, {
            title: this.$lang.shut_down,
            id: "4"
          }, {
            title: this.$lang.all,
            id: "0"
          }],
          priorityLevelOptions: [{
            id: "high",
            name: this.$lang.high
          }, {
            id: "medium",
            name: this.$lang.centre
          }, {
            id: "low",
            name: this.$lang.low
          }],
          autoRefreshTime: "never",
          ticketTableData: [],
          selectedTableData: [],
          selectedTableDataIds: [],
          btnLoading: !1
        };
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData(), this.getDepartmentData(), this.userTastes();
      },
      methods: {
        userTastes: function () {
          var e = this;
          clearInterval(this.timer);
          var t = localStorage.getItem("userTastes");
          if (t) {
            var a = t;
            if (this.autoRefreshTime = a, "never" === a) return void clearInterval(this.timer);
            "never" !== a || "custom" !== a ? this.timer = setInterval(function () {
              e.getData();
            }, 60 * parseFloat(a) * 1e3) : clearInterval(this.timer);
          }
        },
        handleClick: function (e) {
          window.cancel(), this.search.status = "0" == e.name ? "" : parseFloat(e.name), this.getData();
        },
        changeSearchWarpper: function () {
          this.searchWarpper = !this.searchWarpper;
        },
        adSearch: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n, i, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return r = {}, Object.assign(r, t.$route.query), r.page = e, r.table = t.$route.query.type, r.limit = Number(localStorage.getItem("limit")) || 50, a.next = 7, Object(s["a"])(r);
                case 7:
                  n = a.sent, i = n.data, t.ticketTableData = i.data, t.vuexTotal = i.sum, t.btnLoading = !1, o = JSON.parse(JSON.stringify(t.$route.query)), o.page = e, delete o.request_time, t.$router.push({
                    query: u()({}, o)
                  });
                case 16:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        adSizeChange: function (e) {
          this.adSearch(e);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.search.username = e.username, this.search.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(o["f"])(e);
                case 2:
                  if (n = r.sent, i = n.data, 200 === i.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(i.msg), r.abrupt("return");
                case 7:
                  i.data.length ? t(i.data) : (s = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(s));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n, i, o, l, u;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.$urlUpdate(e.search, location.href, e.$route.query), !e.$route.query.type || e.OriginalSearch) {
                    t.next = 21;
                    break;
                  }
                  return e.tableLoading = !0, e.adPageFlag = !0, a = {}, Object.assign(a, e.$route.query), a.table = e.$route.query.type, a.limit = Number(localStorage.getItem("limit")) || 50, e.search.page = e.$route.query.page || 1, delete a.type, t.next = 12, Object(s["a"])(a);
                case 12:
                  r = t.sent, n = r.data, e.ticketTableData = n.data, e.statusOptions = n.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.vuexTotal = n.sum, e.tableLoading = !1, t.next = 57;
                  break;
                case 21:
                  if (!e.$store.state.adFlag || !e.first) {
                    t.next = 31;
                    break;
                  }
                  e.adPageFlag = e.$store.state.adFlag, e.ticketTableData = e.$store.state.searchObj.data, e.statusOptions = e.$store.state.searchObj.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.vuexTotal = e.$store.state.searchObj.sum, e.first = !1, e.$store.commit("setAdFlag", !1), t.next = 57;
                  break;
                case 31:
                  return e.ticketTableData = [], e.tableLoading = !0, t.next = 35, Object(c["n"])(e.search);
                case 35:
                  if (i = t.sent, o = i.data, e.total = o.data.sum, 200 === o.status) {
                    t.next = 41;
                    break;
                  }
                  return e.$message.error(o.msg), t.abrupt("return", !1);
                case 41:
                  e.ticketTableData = o.data.list, e.haveNew = !1, e.statusOptions = o.data.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.total = o.data.sum, e.tableLoading = !1, l = 0;
                case 48:
                  if (!(l < o.data.list.length)) {
                    t.next = 57;
                    break;
                  }
                  if (u = o.data.list[l], !u.admin_unread || 4 === u.status) {
                    t.next = 54;
                    break;
                  }
                  return e.haveNew = !0, e.playMusic(), t.abrupt("return");
                case 54:
                  l++, t.next = 48;
                  break;
                case 57:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        playMusic: function () {
          var e = document.querySelector("#audio"),
            t = 1;
          e.addEventListener("ended", function () {
            this.musicTimer = setTimeout(function () {
              if (t < 2) {
                try {
                  e.play();
                } catch (a) {}
                t++;
              }
            }, 0);
          }, !1);
          try {
            e.play();
          } catch (a) {}
        },
        getUserData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["k"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.customerOptions = r.data;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getDepartmentData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["l"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.deptOptions = r.data;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.search.page = 1, t.getData();
                case 2:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.getData();
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        searchHandleClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.activeName = "", this.search.page = 1, this.getData();
        },
        resetHandleClick: function () {
          this.activeName = "", this.search.username = void 0, this.$refs.elForm.resetFields();
        },
        autoRefreshHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["r"])({
                    ticket_refresh: e.autoRefreshTime
                  });
                case 2:
                  a = t.sent, r = a.data, 200 === r.status ? (e.$message.success(e.$lang.set_succeed), localStorage.setItem("userTastes", r.data.ticket_refresh), e.userTastes()) : e.$message.warning(r.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        showAllHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.search.status = 0, e.btnLoading = !0, t.next = 4, e.getData();
                case 4:
                  e.btnLoading = !1, e.$message.success(e.$lang.request_succeed);
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        newTicketHandleClick: function () {
          this.$router.push("/add-support-ticket");
        },
        handleSelectionChange: function (e) {
          var t = this;
          this.selectedTableData = e, (this.selectedTableData || []).forEach(function (e) {
            t.selectedTableDataIds.push(e.id);
          });
        },
        mergeTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.selectedTableData.length) {
                    t.next = 4;
                    break;
                  }
                  e.$message.warning(e.$lang.select_operate_data), t.next = 11;
                  break;
                case 4:
                  return e.mergeLoading = !0, t.next = 7, Object(c["p"])({
                    id: e.selectedTableDataIds
                  });
                case 7:
                  a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.mergeLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        closeTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.selectedTableData.length) {
                    t.next = 4;
                    break;
                  }
                  e.$message.warning(e.$lang.select_operate_data), t.next = 11;
                  break;
                case 4:
                  return e.closeLoading = !0, t.next = 7, Object(c["c"])({
                    id: e.selectedTableDataIds
                  });
                case 7:
                  a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.closeLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        deleteTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  0 === e.selectedTableData.length ? e.$message.warning(e.$lang.select_operate_data) : e.$confirm(e.$lang.will_delete_data, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
                    var a, r;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          return e.deleteLoading = !0, t.next = 3, Object(c["f"])({
                            id: e.selectedTableDataIds
                          });
                        case 3:
                          a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.deleteLoading = !1;
                        case 7:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  }))).catch(function () {});
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toDetail: function (e, t) {
          this.$router.push({
            path: "/support-ticket-detail",
            query: {
              id: e,
              tid: t
            }
          });
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1), clearInterval(this.timer), clearInterval(this.musicTimer);
      },
      watch: {
        vuexData: function (e) {
          this.adPageFlag = !0, this.ticketTableData = e.data, this.statusOptions = e.ticket_status, this.statusOptions.unshift({
            color: "#000000",
            id: 0,
            title: this.$lang.free_position
          }), this.vuexTotal = e.sum, this.OriginalSearch = !1, this.$store.commit("setAdFlag", !1), this.first = !1;
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      mounted: function () {}
    },
    p = d,
    h = (a("9d7ee"), a("2877")),
    m = Object(h["a"])(p, r, n, !1, null, "754dded1", null);
  t["default"] = m.exports;
}
