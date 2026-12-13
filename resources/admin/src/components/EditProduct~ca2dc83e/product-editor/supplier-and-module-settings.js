        optTypeChange: function () {
          "zjmf_api" === this.zjmfApitypeShow ? "percent" === this.editProductFormData.upstream_price_type ? this.optType = 1 : "custom" === this.editProductFormData.upstream_price_type && (this.optType = 2) : this.optType = 3;
        },
        groupChange: function (e) {
          this.UpstreamProductsOptions = [], this.editProductFormData.upstream_pid = "", this.getModule(e, "handle"), this.zjmfApitypeShow = e ? this.server_groupOptions.filter(function (t) {
            return t.id == e;
          })[0].type : "";
          var t = this.server_groupOptions.filter(function (t) {
            return t.id == e;
          })[0].type;
          "zjmf_api" === t && this.getUpstreamProducts();
        },
        getUpstreamProducts: function () {
          if (!Number.isSafeInteger(Number(this.editProductFormData.server_group)) || Number(this.editProductFormData.server_group) <= 0) {
            this.UpstreamProductsOptions = [], this.pullingFlag = false;
            return Promise.resolve();
          }
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.pullingFlag = !0, t.next = 3, Object(o["z"])({
                    id: e.editProductFormData.server_group
                  });
                case 3:
                  r = t.sent, c = r.data, 200 !== c.status ? e.$message.error(c.msg) : (e.UpstreamProductsOptions = c.data, e.product_type = c.product_type, e.upstreamProdcutInfo.currency = c.currency, e.upstreamProdcutInfo.rate = c.rate || "1", e.upstreamProdcutInfo.upstream_currency = c.upstream_currency), e.pullingFlag = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        syncApiData: function () {
          var e = this;
          (this.UpstreamProductsOptions || []).forEach(function (t) {
            (t.products || []).forEach(function () {
              var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
                return regeneratorRuntime.wrap(function (t) {
                  while (1) switch (t.prev = t.next) {
                    case 0:
                      r.id === e.editProductFormData.upstream_pid && e.editProductFormData.type !== r.type ? e.$confirm(e.$createElement("div", [
                        e.$lang.your_product_type_is, e.$createElement("strong", [e.product_type[e.editProductFormData.type]]), e.$createElement("br"),
                        e.$lang.upstream_product_type_you_selected_is, e.$createElement("strong", [e.product_type[r.type]]), e.$createElement("br"),
                        e.$lang.product_type_inconsistent_force_the_product_changed, e.$createElement("strong", [e.product_type[r.type]])
                      ]), e.$lang.hint, {
                        confirmButtonText: e.$lang.confirm,
                        cancelButtonText: e.$lang.cancel,
                        type: ""
                      }).then(function () {
                        e.upstreamProdcutInfo.upstream_currency !== e.upstreamProdcutInfo.currency ? e.currencyDiff() : e.syncApiDataInterface();
                      }).catch(function () {}) : e.upstreamProdcutInfo.upstream_currency !== e.upstreamProdcutInfo.currency ? e.currencyDiff() : e.syncApiDataInterface();
                    case 1:
                    case "end":
                      return t.stop();
                  }
                }, t);
              }));
              return function (e) {
                return t.apply(this, arguments);
              };
            }());
          });
        },
        syncApiDataInterface: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function r() {
            var c, a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return c = {
                    pid: t.productId,
                    upstream_pid: t.editProductFormData.upstream_pid,
                    zjmf_finance_api_id: t.editProductFormData.server_group,
                    api_type: t.editProductFormData.api_type,
                    rate: e,
                    upstream_price_type: t.editProductFormData.upstream_price_type,
                    upstream_price_value: t.editProductFormData.upstream_price_value
                  }, t.syncLoading = !0, r.next = 4, Object(o["C"])(c);
                case 4:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData(), t.getUpstreamProducts()), t.syncLoading = !1;
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        currencyDiff: function () {
          var e = this;
          if (1 === this.isResource) {
            return this.syncApiDataInterface(this.upstreamProdcutInfo.rate);
          }
          return this.$prompt(this.$createElement("div", [
            this.$lang.currency_inconsistency, this.$createElement("br"),
            this.$lang.your_current_currency_code_is, this.$createElement("strong", [this.upstreamProdcutInfo.currency]), this.$createElement("br"),
            this.$lang.upstream_currency_code_is, this.$createElement("strong", [this.upstreamProdcutInfo.upstream_currency]), this.$createElement("br"),
            this.$lang.exchange_rate_proportion, this.$lang.click_ok_will_convert_corresponding_amount
          ]), this.$lang.click_ok_will_convert_corresponding_amount, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "",
            inputType: "number",
            inputValue: this.upstreamProdcutInfo.rate == null ? "" : String(this.upstreamProdcutInfo.rate)
          }).then(function (result) {
            e.syncApiDataInterface(result.value);
          }, function () {});
        },
        priceTypeChange: function () {
          "zjmf_api" === this.zjmfApitypeShow && this.getUpstreamPrice(), this.optTypeChange();
        },
        apiTypeChange: function (e) {
          "handle" === e && (this.editProductFormData.server_group = void 0, this.editProductFormData.upstream_pid = void 0, this.UpstreamProductsOptions = []), "manual" == this.editProductFormData.api_type ? this.server_groupOptions = this.serverGroup.zjmf_api : this.server_groupOptions = this.serverGroup[this.editProductFormData.api_type], "normal" === this.editProductFormData.api_type && ("dcim" === this.editProductFormData.type ? this.server_groupOptions = this.server_groupOptions.filter(function (e) {
            return "dcim" === e.system_type || "normal" === e.system_type;
          }) : "dcimcloud" === this.editProductFormData.type ? this.server_groupOptions = this.server_groupOptions.filter(function (e) {
            return "dcimcloud" === e.system_type || "normal" === e.system_type;
          }) : this.server_groupOptions = this.server_groupOptions.filter(function (e) {
            return "dcim" !== e.system_type && "dcimcloud" !== e.system_type;
          })), "zjmf_api" === this.zjmfApitypeShow && this.getUpstreamPrice(), this.optTypeChange();
        },
        getUpstreamPrice: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["y"])({
                    pid: e.productId
                  });
                case 2:
                  r = t.sent, c = r.data, 200 !== c.status ? e.$message.error(c.msg) : ((e.tempTableData || []).forEach(function (e) {
                    (c.data.product_pricing || []).forEach(function (t) {
                      t.fourly = "-1.00" == t.fourly ? "0.00" : t.fourly, t.annually = "-1.00" == t.annually ? "0.00" : t.annually, t.biennially = "-1.00" == t.biennially ? "0.00" : t.biennially, t.day = "-1.00" == t.day ? "0.00" : t.day, t.eightly = "-1.00" == t.eightly ? "0.00" : t.eightly, t.fively = "-1.00" == t.fively ? "0.00" : t.fively, t.hour = "-1.00" == t.hour ? "0.00" : t.hour, t.ninely = "-1.00" == t.ninely ? "0.00" : t.ninely, t.onetime = "-1.00" == t.onetime ? "0.00" : t.onetime, t.ontrial = "-1.00" == t.ontrial ? "0.00" : t.ontrial, t.semiannually = "-1.00" == t.semiannually ? "0.00" : t.semiannually, t.sevenly = "-1.00" == t.sevenly ? "0.00" : t.sevenly, t.sixly = "-1.00" == t.sixly ? "0.00" : t.sixly, t.tenly = "-1.00" == t.tenly ? "0.00" : t.tenly, t.triennially = "-1.00" == t.triennially ? "0.00" : t.triennially, e.currencyCost = t;
                    });
                  }), e.tableData = e.tempTableData, e.flag = c.data.flag, e.defaultPlan());
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getModule: function (e, t) {
          var r = this;
          return Object(n["a"])(regeneratorRuntime.mark(function c() {
            var a, n;
            return regeneratorRuntime.wrap(function (c) {
              while (1) switch (c.prev = c.next) {
                case 0:
                  return c.next = 2, Object(o["u"])(e);
                case 2:
                  if (a = c.sent, n = a.data, 200 === n.status) {
                    c.next = 6;
                    break;
                  }
                  return c.abrupt("return", !1);
                case 6:
                  r.modulesList = n.data, t || r.moduleData(r.product, r.modulesList), r.moduleMeta = {
                    APIVersion: n.module_meta ? n.module_meta.APIVersion : "",
                    HelpDoc: n.module_meta ? n.module_meta.HelpDoc : ""
                  };
                case 9:
                case "end":
                  return c.stop();
              }
            }, c);
          }))();
        },
        priceData: function (e, t) {
          var r = this;
          return (e || []).forEach(function (e) {
            (t || []).forEach(function (t) {
              if (e.id === t.currency) {
                var c = {
                  monthly: 1,
                  quarterly: 3,
                  semiannually: 6,
                  annually: 12,
                  biennially: 24,
                  triennially: 36,
                  fourly: 48,
                  fively: 60,
                  sixly: 72,
                  sevenly: 84,
                  eightly: 96,
                  ninely: 108,
                  tenly: 120
                };
                e.price_plan = JSON.parse(localStorage.getItem("localProRatio")) || c, e.currency = t, e.currency.code = e.code, Number(e.currency.onetime) < 0 ? r.$set(e, "checkedOne", !1) : r.$set(e, "checkedOne", !0), Number(e.currency.monthly) < 0 ? (r.$set(e, "checkedMonth", !1), e.currency.monthly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedMonth", !0), Number(e.currency.quarterly) < 0 ? (r.$set(e, "checkedQuarter", !1), e.currency.quarterly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedQuarter", !0), Number(e.currency.semiannually) < 0 ? (r.$set(e, "checkedHafe", !1), e.currency.semiannually = parseFloat(0).toFixed(2)) : r.$set(e, "checkedHafe", !0), Number(e.currency.annually) < 0 ? (r.$set(e, "checkedYear", !1), e.currency.annually = parseFloat(0).toFixed(2)) : r.$set(e, "checkedYear", !0), Number(e.currency.biennially) < 0 ? (r.$set(e, "checkedTwo", !1), e.currency.biennially = parseFloat(0).toFixed(2)) : r.$set(e, "checkedTwo", !0), Number(e.currency.triennially) < 0 ? (r.$set(e, "checkedThree", !1), e.currency.triennially = parseFloat(0).toFixed(2)) : r.$set(e, "checkedThree", !0), Number(e.currency.fourly) < 0 ? (r.$set(e, "checkedFour", !1), e.currency.fourly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedFour", !0), Number(e.currency.fively) < 0 ? (r.$set(e, "checkedFive", !1), e.currency.fively = parseFloat(0).toFixed(2)) : r.$set(e, "checkedFive", !0), Number(e.currency.sixly) < 0 ? (r.$set(e, "checkedSix", !1), e.currency.sixly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedSix", !0), Number(e.currency.sevenly) < 0 ? (r.$set(e, "checkedSeven", !1), e.currency.sevenly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedSeven", !0), Number(e.currency.eightly) < 0 ? (r.$set(e, "checkedEight", !1), e.currency.eightly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedEight", !0), Number(e.currency.ninely) < 0 ? (r.$set(e, "checkedNine", !1), e.currency.ninely = parseFloat(0).toFixed(2)) : r.$set(e, "checkedNine", !0), Number(e.currency.tenly) < 0 ? (r.$set(e, "checkedTen", !1), e.currency.tenly = parseFloat(0).toFixed(2)) : r.$set(e, "checkedTen", !0), Number(e.currency.day) < 0 ? (r.$set(e, "checkedDay", !1), e.currency.day = parseFloat(0).toFixed(2)) : r.$set(e, "checkedDay", !0), Number(e.currency.hour) < 0 ? (r.$set(e, "checkedHour", !1), e.currency.hour = parseFloat(0).toFixed(2)) : r.$set(e, "checkedHour", !0);
              }
            });
          }), e;
        },
        moduleData: function (e, t) {
          var r = this;
          if (!e && !t) return !1;
          var c = function (c) {
            if (c.startsWith("config_option") && !c.endsWith("_upgrade") && e[c]) {
              var a = c.replace("config_option", "");
              (t || []).forEach(function (t, n) {
                n === a - 1 && (t.default = e[c], r.$forceUpdate());
              });
            }
          };
          for (var a in e) c(a);
        },
