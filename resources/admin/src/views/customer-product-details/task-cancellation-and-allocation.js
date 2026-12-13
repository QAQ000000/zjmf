      productCancelTask: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.$confirm(e.$lang.will_cancel_operation, e.$lang.hint, {
                  confirmButtonText: e.$lang.confirm,
                  cancelButtonText: e.$lang.cancel,
                  type: "warning"
                }).then(function () {
                  e.$message.success(e.$lang.wait_cancell_request);
                  var t = {
                    id: e.pageData.host_data.upper_reaches_res
                  };
                  Object(c["z"])(t).then(function (t) {
                    200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.reinstallProgress = !1, e.getData());
                  });
                }).catch(function () {});
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      distributionSuccess: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                if (!e) {
                  a.next = 9;
                  break;
                }
                return t.distributionVis = !1, Object.assign(t.$refs.distributionDia, t.$refs.distributionDia.$options.data()), a.next = 5, t.getData();
              case 5:
                t.getProductsList(), t.getPromo(), t.getGetways();
              case 9:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
      openDistribution: function () {
        this.$eventBus.$emit("busManualInfo", this.manualInfo), this.distributionVis = !0;
      },
      clearUid: function () {
        this.diaformData.transfer_uid = "";
      },
      handleSelect: function (e) {
        "notFound" !== e.type && (this.diaformData.username = e.username, this.diaformData.transfer_uid = e.id);
      },
      querySearchAsync: function (e, t) {
        var a = this;
        return Object(s["a"])(regeneratorRuntime.mark(function r() {
          var n, s, i;
          return regeneratorRuntime.wrap(function (r) {
            while (1) switch (r.prev = r.next) {
              case 0:
                return r.next = 2, Object(d["f"])(e);
              case 2:
                if (n = r.sent, s = n.data, 200 === s.status) {
                  r.next = 7;
                  break;
                }
                return a.$message.error(s.msg), r.abrupt("return");
              case 7:
                s.data.length ? t(s.data) : (i = [{
                  username: a.$lang.no_relevant_data_could_be_found,
                  type: "notFound"
                }], t(i));
              case 8:
              case "end":
                return r.stop();
            }
          }, r);
        }))();
      },
      searchFlow() {
        this.$store.commit("setFlow", {});
        return this.$router.push({
          name: "transactions",
          query: {id: this.$route.query.id, hid: this.hid}
        });
      },
      searchBill() {
        this.$store.commit("setBill", {});
        return this.$router.push({
          name: "bill",
          query: {id: this.$route.query.id, hid: this.hid}
        });
      },
      searchWork() {
        this.$store.commit("setWorkOrder", {});
        return this.$router.push({
          name: "tickets",
          query: {id: this.$route.query.id, hostid: this.hid}
        });
      },
