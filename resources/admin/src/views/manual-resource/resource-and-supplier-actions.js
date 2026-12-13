        toAdd: function () {
          this.$router.push({
            name: "upStreamEdit"
          });
        },
        toAddResource: function () {
          this.$route.query.id ? this.$router.push({
            path: "addOrEdit-resource",
            query: {
              supplier: 1,
              aid: this.$route.query.id
            }
          }) : this.$router.push({
            name: "addOrEditResource"
          });
        },
        companyNameAndUserName: function (e) {
          return e.companyname ? "".concat(e.username, "(").concat(e.companyname, ")") : e.username;
        },
        changeTypeOption: function (e) {
          3 === e && (this.paymentOptions = [], this.getpayType());
        },
        searchHandeClick: function () {
          this.getData(this.search);
        },
        searchHandeClick2: function () {
          this.getData2(this.search2);
        },
        editUpStream: function (e) {
          var t = e.id;
          this.$router.push({
            path: "/upStream-edit",
            query: {
              id: t
            }
          });
        },
        editResource: function (e) {
          var t = e.id;
          this.$route.query.id ? this.$router.push({
            path: "/addOrEdit-resource",
            query: {
              supplier: 1,
              aid: this.$route.query.id,
              id: t
            }
          }) : this.$router.push({
            path: "/addOrEdit-resource",
            query: {
              id: t
            }
          });
        },
        deleteResourceManageData: function (e) {
          var t = this;
          this.$confirm("此操作将永久删除该资源, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, r.next = 3, Object(c["k"])(a);
                case 3:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), r.abrupt("return", !1);
                case 10:
                  t.$message.success(s.msg), t.getData(t.search);
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        deleteResource: function (e) {
          var t = this;
          this.$confirm(this.$lang.action_permanent_delete_resource, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, r.next = 3, Object(c["k"])(a);
                case 3:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), r.abrupt("return", !1);
                case 10:
                  t.$message.success(s.msg), t.getData(t.search);
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        deleteUpStream: function (e) {
          var t = this;
          this.$confirm("此操作将永久删除该上游, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, r.next = 3, Object(c["l"])(a);
                case 3:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), r.abrupt("return", !1);
                case 10:
                  t.$message.success(s.msg), t.getData2(t.search2);
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 50, this.search.in_ip = void 0, this.search.pid = void 0;
        },
        clearSearchHandleClick2: function () {
          this.search2.page = 1, this.search2.limit = 50, this.search2.name = void 0, this.search2.phone = void 0, this.search2.sort = "desc", this.showSearchArea2 = !1, this.getData2(this.search2);
        },
