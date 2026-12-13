        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n, s, i, o, u, l, p, d, m, h, g, f, b, w;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.tableLoading = !0, r = e.search, e.$route.query.id && (r.api_id = e.$route.query.id), t.next = 6, Object(c["r"])(r);
                case 6:
                  if (a = t.sent, n = a.data, 200 !== n.status) e.$message.error(n.msg);else {
                    for (s = 0; s < n.data.length; s++) i = n.data[s], i.loading = !1, i.timer = null, i.result = null, o = Math.abs(e.$moment(1e3 * i.nextduedate).diff(e.$moment(1e3 * i.paid_time), "days") || 0), i.nextColor = o > 10 && 0 !== o ? "red" : "", (i.button.includes("reinstall") || i.button.includes("crackPass")) && (i.reinstallObj = {});
                    for (e.typeSelectOption = n.apis, e.tableData = n.data, e.pageInfo.total = n.total, e.tableLoading = !1, u = 0; u < n.data.length; u++) l = n.data[u], l.button.includes("reinstall") || l.button.includes("crackPass");
                    for (p = 0; p < n.data.length; p++) d = n.data[p], d.button.includes("reinstall") || d.button.includes("crackPass");
                    if (e.$route.params.id) {
                      for (m = e.$route.params.type, h = e.$route.params.id, g = n.data, f = {}, b = 0; b < g.length; b++) w = g[b], w.id === h && (f = w);
                      "ipmi" === m ? e.refreshRow(f) : "dcim_client" === m && e.dcimRefreshRow(f);
                    }
                  }
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getData2: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e || (t.search2.type = "all"), r.next = 3, Object(c["s"])(t.search2);
                case 3:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 8;
                    break;
                  }
                  return n.msg && t.$message.error(n.msg), r.abrupt("return");
                case 8:
                  e || (t.typeSelectOption = n.data), t.tableData02 = n.data, t.pageInfo2.total02 = n.total;
                case 11:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.search.limit = e, t.getData(t.search);
                case 2:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.search2.limit = e, t.getData2();
                case 2:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        currentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.search.page = e, t.getData(t.search);
                case 2:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.search2.page = e, t.getData2();
                case 2:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.withdrawDepositVis = !1, this.withdrawDepositData = {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          };
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.withdrawDepositVis = !1, this.isReject = !1, this.isPass = !1;
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        sortChange: function (e, t, r) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData(this.search);
        },
        sortChange2: function (e, t, r) {
          this.search2.order = e.prop, "ascending" === e.order ? this.search2.sort = "asc" : this.search2.sort = "desc", this.getData2(this.search2);
        }
      },
