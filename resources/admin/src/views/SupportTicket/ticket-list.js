// Baseline module 8a83 in js/SupportTicket~31ecd969.f697f0e6.js:1:638
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("4160");
  a("b0c0");
  a("a9e3");
  a("ac1f");
  a("841c");
  a("1276");
  a("159b");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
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
        adSearch: async function (page) {
          const query = Object.assign({}, this.$route.query);
          query.page = page;
          query.table = this.$route.query.type;
          query.limit = Number(localStorage.getItem("limit")) || 50;
          const { data } = await Object(s["a"])(query);
          this.ticketTableData = data.data;
          this.vuexTotal = data.sum;
          this.btnLoading = false;
          const routeQuery = JSON.parse(JSON.stringify(this.$route.query));
          routeQuery.page = page;
          delete routeQuery.request_time;
          this.$router.push({ query: u()({}, routeQuery) });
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
        querySearchAsync: async function (query, callback) {
          const { data } = await Object(o["f"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        getData: async function () {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          if (this.$route.query.type && !this.OriginalSearch) {
            this.tableLoading = true;
            this.adPageFlag = true;
            const query = Object.assign({}, this.$route.query);
            query.table = this.$route.query.type;
            query.limit = Number(localStorage.getItem("limit")) || 50;
            this.search.page = this.$route.query.page || 1;
            delete query.type;
            const { data } = await Object(s["a"])(query);
            this.ticketTableData = data.data;
            this.statusOptions = data.ticket_status;
            this.statusOptions.unshift({ color: "#000000", id: 0, title: this.$lang.free_position });
            this.vuexTotal = data.sum;
            this.tableLoading = false;
            return;
          }
          if (this.$store.state.adFlag && this.first) {
            this.adPageFlag = this.$store.state.adFlag;
            this.ticketTableData = this.$store.state.searchObj.data;
            this.statusOptions = this.$store.state.searchObj.ticket_status;
            this.statusOptions.unshift({ color: "#000000", id: 0, title: this.$lang.free_position });
            this.vuexTotal = this.$store.state.searchObj.sum;
            this.first = false;
            this.$store.commit("setAdFlag", false);
            return;
          }
          this.ticketTableData = [];
          this.tableLoading = true;
          const { data } = await Object(c["n"])(this.search);
          this.total = data.data.sum;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          this.ticketTableData = data.data.list;
          this.haveNew = false;
          this.statusOptions = data.data.ticket_status;
          this.statusOptions.unshift({ color: "#000000", id: 0, title: this.$lang.free_position });
          this.total = data.data.sum;
          this.tableLoading = false;
          for (let index = 0; index < data.data.list.length; index++) {
            const ticket = data.data.list[index];
            if (ticket.admin_unread && ticket.status !== 4) {
              this.haveNew = true;
              this.playMusic();
              return;
            }
          }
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
        getUserData: async function () {
          const { data } = await Object(c["k"])();
          if (data.status !== 200) return false;
          this.customerOptions = data.data;
        },
        getDepartmentData: async function () {
          const { data } = await Object(c["l"])();
          if (data.status !== 200) return false;
          this.deptOptions = data.data;
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        handleSizeChange: async function () {
          this.search.page = 1;
          this.getData();
        },
        handleCurrentChange: async function () {
          this.getData();
        },
        searchHandleClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.activeName = "", this.search.page = 1, this.getData();
        },
        resetHandleClick: function () {
          this.activeName = "", this.search.username = void 0, this.$refs.elForm.resetFields();
        },
        autoRefreshHandleClick: async function () {
          const { data } = await Object(c["r"])({ ticket_refresh: this.autoRefreshTime });
          if (data.status === 200) {
            this.$message.success(this.$lang.set_succeed);
            localStorage.setItem("userTastes", data.data.ticket_refresh);
            this.userTastes();
          } else {
            this.$message.warning(data.msg);
          }
        },
        showAllHandleClick: async function () {
          this.search.status = 0;
          this.btnLoading = true;
          await this.getData();
          this.btnLoading = false;
          this.$message.success(this.$lang.request_succeed);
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
        mergeTicketHandleClick: async function () {
          if (this.selectedTableData.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.mergeLoading = true;
          const { data } = await Object(c["p"])({ id: this.selectedTableDataIds });
          if (data.status === 200) this.getData();
          else this.$message.warning(data.msg);
          this.mergeLoading = false;
        },
        closeTicketHandleClick: async function () {
          if (this.selectedTableData.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.closeLoading = true;
          const { data } = await Object(c["c"])({ id: this.selectedTableDataIds });
          if (data.status === 200) this.getData();
          else this.$message.warning(data.msg);
          this.closeLoading = false;
        },
        deleteTicketHandleClick: async function () {
          if (this.selectedTableData.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.deleteLoading = true;
            const { data } = await Object(c["f"])({ id: this.selectedTableDataIds });
            if (data.status === 200) this.getData();
            else this.$message.warning(data.msg);
            this.deleteLoading = false;
          }).catch(function () {});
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
