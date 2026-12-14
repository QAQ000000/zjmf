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
        getUpstreamProducts: async function () {
          if (!Number.isSafeInteger(Number(this.editProductFormData.server_group)) || Number(this.editProductFormData.server_group) <= 0) {
            this.UpstreamProductsOptions = [], this.pullingFlag = false;
            return;
          }
          this.pullingFlag = true;
          const {data} = await fetchUpstreamProducts({id: this.editProductFormData.server_group});
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.UpstreamProductsOptions = data.data;
            this.product_type = data.product_type;
            this.upstreamProdcutInfo.currency = data.currency;
            this.upstreamProdcutInfo.rate = data.rate || "1";
            this.upstreamProdcutInfo.upstream_currency = data.upstream_currency;
          }
          this.pullingFlag = false;
        },
        syncApiData: function () {
          const sync = () => {
            if (this.upstreamProdcutInfo.upstream_currency !== this.upstreamProdcutInfo.currency) {
              this.currencyDiff();
            } else {
              this.syncApiDataInterface();
            }
          };
          (this.UpstreamProductsOptions || []).forEach(group => {
            (group.products || []).forEach(async product => {
              if (product.id === this.editProductFormData.upstream_pid && this.editProductFormData.type !== product.type) {
                this.$confirm(this.$createElement("div", [
                  this.$lang.your_product_type_is, this.$createElement("strong", [this.product_type[this.editProductFormData.type]]), this.$createElement("br"),
                  this.$lang.upstream_product_type_you_selected_is, this.$createElement("strong", [this.product_type[product.type]]), this.$createElement("br"),
                  this.$lang.product_type_inconsistent_force_the_product_changed, this.$createElement("strong", [this.product_type[product.type]])
                ]), this.$lang.hint, {
                  confirmButtonText: this.$lang.confirm,
                  cancelButtonText: this.$lang.cancel,
                  type: ""
                }).then(sync).catch(function () {});
              } else {
                sync();
              }
            });
          });
        },
        syncApiDataInterface: async function (rate) {
          const payload = {
            pid: this.productId,
            upstream_pid: this.editProductFormData.upstream_pid,
            zjmf_finance_api_id: this.editProductFormData.server_group,
            api_type: this.editProductFormData.api_type,
            rate,
            upstream_price_type: this.editProductFormData.upstream_price_type,
            upstream_price_value: this.editProductFormData.upstream_price_value
          };
          this.syncLoading = true;
          const {data} = await syncSupplierProduct(payload);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
            this.getUpstreamProducts();
          }
          this.syncLoading = false;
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
        getUpstreamPrice: async function () {
          const {data} = await fetchUpstreamPricing({pid: this.productId});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          const cycles = ["fourly", "annually", "biennially", "day", "eightly", "fively", "hour", "ninely", "onetime",
            "ontrial", "semiannually", "sevenly", "sixly", "tenly", "triennially"];
          (this.tempTableData || []).forEach(row => {
            (data.data.product_pricing || []).forEach(price => {
              for (const cycle of cycles) price[cycle] = "-1.00" == price[cycle] ? "0.00" : price[cycle];
              row.currencyCost = price;
            });
          });
          this.tableData = this.tempTableData;
          this.flag = data.data.flag;
          this.defaultPlan();
        },
        getModule: async function (group, source) {
          const {data} = await fetchModuleOptions(group);
          if (data.status !== 200) return false;
          this.modulesList = data.data;
          if (!source) this.moduleData(this.product, this.modulesList);
          this.moduleMeta = {
            APIVersion: data.module_meta ? data.module_meta.APIVersion : "",
            HelpDoc: data.module_meta ? data.module_meta.HelpDoc : ""
          };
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
