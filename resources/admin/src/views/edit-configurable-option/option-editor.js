        async addConfigPage() {
          const { data } = await Object(l["a"])({ gid: this.groupId, pid: this.pid });
          if (data.status === 200) {
            this.group_list.push({ id: 2 * new Date().getTime() + "addNull", sub_son: [] });
            if (this.pid) {
              this.payTypeTitleList = this.payTypeTitleList.filter(title => {
                return 1 === data.data.pay_ontrial_status ? "free" === data.data.paytype ? "ontrial" === title.value || "free" === title.value : "onetime" === data.data.paytype ? "ontrial" === title.value || "onetime" === title.value : "hour" === data.data.paytype ? "ontrial" === title.value || "hour" === title.value : "day" === data.data.paytype ? "ontrial" === title.value || "day" === title.value : data.data.pay_type_recurring.includes(title.value) : "free" === data.data.paytype ? "free" === title.value : "onetime" === data.data.paytype ? "onetime" === title.value : "hour" === data.data.paytype ? "hour" === title.value : "day" === data.data.paytype ? "day" === title.value : data.data.pay_type_recurring.includes(title.value);
              });
            }
            this.option_typeOptions = data.data.type;
          } else {
            this.$message.error(data.msg);
          }
          this.pageLoading = false;
        },
        async editConfigPage(optionType) {
          const t = this;
          const { data: o } = await Object(l["i"])(t.optionId, {
            pid: t.pid,
            option_type: optionType || undefined,
            sub_id: t.updateSubId,
            get_focus: t.getFocus
          });
          if (o.status === 200) {
            if (t.pid) {
              t.payTypeTitleList = t.payTypeTitleList.filter(function (e) {
                return 1 === o.pay_ontrial_status ? "free" === o.pay_type ? "ontrial" === e.value || "free" === e.value : "onetime" === o.pay_type ? "ontrial" === e.value || "onetime" === e.value : "hour" === o.pay_type ? "ontrial" === e.value || "hour" === e.value : "day" === o.pay_type ? "ontrial" === e.value || "day" === e.value : o.pay_type_recurring.includes(e.value) : "free" === o.pay_type ? "free" === e.value : "onetime" === o.pay_type ? "onetime" === e.value : "hour" === o.pay_type ? "hour" === e.value : "day" === o.pay_type ? "day" === e.value : o.pay_type_recurring.includes(e.value);
              });
              t.setupPriceCodeArr = t.setupPriceCodeArr.filter(function (e) {
                if (1 === o.pay_ontrial_status) {
                  if ("free" === o.pay_type) return "ontrial" === e || "free" === e;
                  if ("onetime" === o.pay_type) return "ontrialfee" === e || "osetupfee" === e;
                  if ("hour" === o.pay_type) ;else if ("day" !== o.pay_type) return o.pay_type_recurring.includes(t.setupfeeToPrice(e));
                } else {
                  if ("free" === o.pay_type) return "free" === e;
                  if ("onetime" === o.pay_type) return "osetupfee" === e;
                  if ("hour" === o.pay_type) ;else if ("day" !== o.pay_type) return o.pay_type_recurring.includes(t.setupfeeToPrice(e));
                }
              });
              t.priceCodeArr = t.priceCodeArr.filter(function (e) {
                return 1 === o.pay_ontrial_status ? "free" === o.pay_type ? "ontrial" === e || "free" === e : "onetime" === o.pay_type ? "ontrial" === e || "onetime" === e : "hour" === o.pay_type ? "ontrial" === e || "hour" === e : "day" === o.pay_type ? "ontrial" === e || "day" === e : o.pay_type_recurring.includes(e) : "free" === o.pay_type ? "free" === e : "onetime" === o.pay_type ? "onetime" === e : "hour" === o.pay_type ? "hour" === e : "day" === o.pay_type ? "day" === e : o.pay_type_recurring.includes(e);
              });
            }
            t.moneyTypeList = o.currencies;
            o.option.addoptionname = t.optionFormData.addoptionname;
            o.option.addsortorder = t.optionFormData.addsortorder;
            o.option.addhidden = t.optionFormData.addhidden;
            if (!t.getFocus) t.optionFormData = o.option;
            (o.suboptions || []).forEach(function (e) {
              e.hidden = Boolean(e.hidden);
              var i = [];
              (e.child || []).forEach(function (e) {
                var a = {
                  setupPrice: [],
                  price: []
                };
                if (a.uid = Object(u["a"])(), a.price_plan = [], t.setupPriceCodeArr.length) (t.setupPriceCodeArr || []).forEach(function (t) {
                  for (var i in e) "id" === i ? a.id = e[i] : "currency" === i ? a.currency = e[i] : "code" === i ? a.code = e[i] : "relid" === i ? a.relid = e[i] : "type" === i ? a.type = e[i] : -1 !== i.indexOf("fee") && t === i && a.setupPrice.push({
                    uid: Object(u["a"])(),
                    payTypeCode: i,
                    price: e[i]
                  });
                });else for (var o in e) "id" === o ? a.id = e[o] : "currency" === o ? a.currency = e[o] : "code" === o ? a.code = e[o] : "relid" === o ? a.relid = e[o] : "type" === o ? a.type = e[o] : o.indexOf("fee");
                if (t.priceCodeArr.length) (t.priceCodeArr || []).forEach(function (i) {
                  for (var o in e) "id" === o ? a.id = e[o] : "currency" === o ? a.currency = e[o] : "code" === o ? a.code = e[o] : "relid" === o ? a.relid = e[o] : "type" === o ? a.type = e[o] : -1 !== o.indexOf("fee") || i === o && (a.price.push({
                    uid: Object(u["a"])(),
                    payTypeCode: o,
                    price: e[o]
                  }), a.price_plan.push({
                    uid: Object(u["a"])(),
                    payTypeCode: o,
                    ratio: JSON.parse(localStorage.getItem("localConfigRatio")) ? JSON.parse(localStorage.getItem("localConfigRatio"))[o] : t.planRatioSet(i)
                  }));
                });else for (var n in e) "id" === n ? a.id = e[n] : "currency" === n ? a.currency = e[n] : "code" === n ? a.code = e[n] : "relid" === n ? a.relid = e[n] : "type" === n ? a.type = e[n] : n.indexOf("fee");
                i.push(a);
              }), e.child = i;
            });
            (o.suboptions || []).forEach(function (e) {
              var i = o.currencies;
              i = i.filter(function (t) {
                var i = e.child.map(function (e) {
                  return e.currency;
                });
                return !i.includes(t.id);
              });
              var a = [];
              (i || []).forEach(function (i) {
                var o = [],
                  n = [],
                  r = [];
                (t.setupPriceCodeArr || []).forEach(function (e) {
                  o.push({
                    uid: Object(u["a"])(),
                    payTypeCode: e,
                    price: "0.00"
                  });
                }), (t.priceCodeArr || []).forEach(function (e) {
                  n.push({
                    uid: Object(u["a"])(),
                    payTypeCode: e,
                    price: "0.00"
                  }), r.push({
                    uid: Object(u["a"])(),
                    payTypeCode: e,
                    ratio: "0.00"
                  });
                }), a.push({
                  id: Object(u["a"])(),
                  currency: i.id,
                  code: i.code,
                  relid: e.id,
                  type: "configoptions",
                  setupPrice: o,
                  price: n,
                  price_plan: r
                });
              }), e.child = e.child.concat(a);
            });
            t.subOptionList = o.suboptions;
            if (t.pricePlan === "close") t.setRateNone();
            t.option_typeOptions = o.type;
            t.optionTypeChange(t.optionFormData.option_type);
            (t.subOptionList || []).forEach(function (e) {
              (e.child || []).forEach(function (t) {
                t.setupPriceCost = [], t.priceCost = [], (e.cost || []).forEach(function (e) {
                  if (t.code === e.code) {
                    var i = function (i) {
                      var a = e[i];
                      (t.setupPrice || []).forEach(function (e) {
                        i === e.payTypeCode && t.setupPriceCost.push({
                          payTypeCode: i,
                          price: a,
                          uid: Object(u["a"])()
                        });
                      }), (t.price || []).forEach(function (e) {
                        i === e.payTypeCode && t.priceCost.push({
                          payTypeCode: i,
                          price: a,
                          uid: Object(u["a"])()
                        });
                      });
                    };
                    for (var a in e) i(a);
                  }
                });
              });
            });
            t.domUpdate = false;
            t.group_list = o.link_age_list;
            t.group_list.map(function (e, i) {
              t.$valIsNull(e.sub_son) || 10 != e.sub_son.length ? t.group_list[i].addShow = !0 : t.group_list[i].addShow = !1;
            });
            t.domUpdate = true;
            setTimeout(function () {
              t.moduleDrag();
            }, 500);
          } else {
            t.$message.error(o.msg);
          }
          t.pageLoading = false;
        },
        saveEditSubmitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return;

            if (!this.optionId) {
              this.optionFormData.gid = Number(this.groupId);
              this.btnLoading = true;
              const { data } = await Object(l["b"])(this.optionFormData);
              if (data.status === 200) {
                this.optionId = data.cid;
                this.$router.push({
                  path: "/edit-configurable-option1",
                  query: { groupId: this.groupId, optionId: this.optionId, pid: this.pid }
                });
                this.$message.success(data.msg);
                this.optionFormData.addoptionname = "";
                this.optionFormData.addsortorder = 0;
                this.optionFormData.addhidden = false;
                this.editConfigPage();
                localStorage.removeItem("priceSubOptionList");
              } else {
                this.$message.error(data.msg);
              }
              this.btnLoading = false;
              return;
            }

            this.optionFormData.gid = Number(this.groupId);
            this.optionFormData.cid = Number(this.optionId);
            this.optionFormData.configoptionname = this.optionFormData.option_name;
            this.optionFormData.configoptiontype = this.optionFormData.option_type;
            const quantityTypes = [4, 7, 9, 11, 14, 15, 16, 17, 18, 19];
            if (quantityTypes.includes(this.optionFormData.option_type)) {
              this.optionFormData.configqtymaximum = this.optionFormData.qty_maximum;
              this.optionFormData.configqtyminimum = this.optionFormData.qty_minimum;
            } else {
              this.optionFormData.qty_maximum = undefined;
              this.optionFormData.qty_minimum = undefined;
            }
            this.optionFormData.optionname = [];
            this.optionFormData.sortorder = [];
            this.optionFormData.hidden = [];
            this.optionFormData.qtymaximum = [];
            this.optionFormData.qtyminimum = [];
            this.optionFormData.price = [];
            (this.moneyTypeList || []).forEach(currency => {
              this.optionFormData.price[currency.id] = [];
              (this.subOptionList || []).forEach(option => {
                this.optionFormData.optionname[option.id] = option.option_name;
                this.optionFormData.sortorder[option.id] = option.sort_order;
                this.optionFormData.hidden[option.id] = option.hidden ? 1 : 0;
                if (quantityTypes.includes(this.optionFormData.option_type)) {
                  this.optionFormData.qtymaximum[option.id] = option.qty_maximum;
                  this.optionFormData.qtyminimum[option.id] = option.qty_minimum;
                }
                this.optionFormData.price[currency.id][option.id] = [];
                (option.child || []).forEach(pricing => {
                  if (currency.id !== pricing.currency) return;
                  pricing.price.concat(pricing.setupPrice).forEach(rate => {
                    this.optionFormData.price[currency.id][option.id][rate.payTypeCode] = rate.price;
                  });
                });
              });
            });
            this.btnLoading = true;
            if (1 == this.optionFormData.option_type || 2 == this.optionFormData.option_type ||
                3 == this.optionFormData.option_type || 5 == this.optionFormData.option_type ||
                12 == this.optionFormData.option_type) {
              this.optionFormData.unit = "";
            }
            const { data } = await Object(l["j"])(this.$qs.stringify(this.optionFormData));
            if (data.status === 200) {
              this.pricePlan = this.optionFormData.addoptionname ? "nopromo" : "close";
              this.$message.success(data.msg);
              this.optionFormData.addoptionname = "";
              this.optionFormData.addsortorder = 0;
              this.optionFormData.addhidden = false;
              this.editConfigPage();
              this.localConfigRatioSet();
              localStorage.removeItem("priceSubOptionList");
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        async saveConfigOptionInfo() {
          this.btnLoading = true;
          const payload = {
            gid: Number(this.groupId),
            option_name: this.optionFormData.option_name,
            option_type: this.optionFormData.option_type,
            linkage_pid: 0,
            is_discount: 0,
            unit: this.optionFormData.unit,
            option_id: this.optionId ? this.optionId : 0,
            notes: this.optionFormData.notes,
            senior: this.optionFormData.senior
          };
          const { data } = await Object(l["p"])(payload);
          this.btnLoading = false;
          if (data.status != 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success("保存成功");
            this.editConfigPage();
          }
        },
        backtHandleClick: function () {
          window.close();
        },
        deleteSubOptionHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(l["f"])(e).then(function (e) {
              200 === e.status ? (t.editConfigPage(), t.$message.success(e.data.msg)) : t.$message.warning(e.data.msg);
            });
          }).catch(function () {});
        },
