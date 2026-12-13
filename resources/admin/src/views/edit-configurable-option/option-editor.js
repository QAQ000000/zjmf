        addConfigPage: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["a"])({
                    gid: e.groupId,
                    pid: e.pid
                  });
                case 2:
                  i = t.sent, a = i.data, 200 !== a.status ? e.$message.error(a.msg) : (e.group_list.push({
                    id: 2 * new Date().getTime() + "addNull",
                    sub_son: []
                  }), e.pid && (e.payTypeTitleList = e.payTypeTitleList.filter(function (e) {
                    return 1 === a.data.pay_ontrial_status ? "free" === a.data.paytype ? "ontrial" === e.value || "free" === e.value : "onetime" === a.data.paytype ? "ontrial" === e.value || "onetime" === e.value : "hour" === a.data.paytype ? "ontrial" === e.value || "hour" === e.value : "day" === a.data.paytype ? "ontrial" === e.value || "day" === e.value : a.data.pay_type_recurring.includes(e.value) : "free" === a.data.paytype ? "free" === e.value : "onetime" === a.data.paytype ? "onetime" === e.value : "hour" === a.data.paytype ? "hour" === e.value : "day" === a.data.paytype ? "day" === e.value : a.data.pay_type_recurring.includes(e.value);
                  })), e.option_typeOptions = a.data.type), e.pageLoading = !1;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editConfigPage: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function i() {
            var a, o;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return i.next = 2, Object(l["i"])(t.optionId, {
                    pid: t.pid,
                    option_type: e || void 0,
                    sub_id: t.updateSubId,
                    get_focus: t.getFocus
                  });
                case 2:
                  a = i.sent, o = a.data, 200 === o.status ? (t.pid && (t.payTypeTitleList = t.payTypeTitleList.filter(function (e) {
                    return 1 === o.pay_ontrial_status ? "free" === o.pay_type ? "ontrial" === e.value || "free" === e.value : "onetime" === o.pay_type ? "ontrial" === e.value || "onetime" === e.value : "hour" === o.pay_type ? "ontrial" === e.value || "hour" === e.value : "day" === o.pay_type ? "ontrial" === e.value || "day" === e.value : o.pay_type_recurring.includes(e.value) : "free" === o.pay_type ? "free" === e.value : "onetime" === o.pay_type ? "onetime" === e.value : "hour" === o.pay_type ? "hour" === e.value : "day" === o.pay_type ? "day" === e.value : o.pay_type_recurring.includes(e.value);
                  }), t.setupPriceCodeArr = t.setupPriceCodeArr.filter(function (e) {
                    if (1 === o.pay_ontrial_status) {
                      if ("free" === o.pay_type) return "ontrial" === e || "free" === e;
                      if ("onetime" === o.pay_type) return "ontrialfee" === e || "osetupfee" === e;
                      if ("hour" === o.pay_type) ;else if ("day" !== o.pay_type) return o.pay_type_recurring.includes(t.setupfeeToPrice(e));
                    } else {
                      if ("free" === o.pay_type) return "free" === e;
                      if ("onetime" === o.pay_type) return "osetupfee" === e;
                      if ("hour" === o.pay_type) ;else if ("day" !== o.pay_type) return o.pay_type_recurring.includes(t.setupfeeToPrice(e));
                    }
                  }), t.priceCodeArr = t.priceCodeArr.filter(function (e) {
                    return 1 === o.pay_ontrial_status ? "free" === o.pay_type ? "ontrial" === e || "free" === e : "onetime" === o.pay_type ? "ontrial" === e || "onetime" === e : "hour" === o.pay_type ? "ontrial" === e || "hour" === e : "day" === o.pay_type ? "ontrial" === e || "day" === e : o.pay_type_recurring.includes(e) : "free" === o.pay_type ? "free" === e : "onetime" === o.pay_type ? "onetime" === e : "hour" === o.pay_type ? "hour" === e : "day" === o.pay_type ? "day" === e : o.pay_type_recurring.includes(e);
                  })), t.moneyTypeList = o.currencies, o.option.addoptionname = t.optionFormData.addoptionname, o.option.addsortorder = t.optionFormData.addsortorder, o.option.addhidden = t.optionFormData.addhidden, t.getFocus || (t.optionFormData = o.option), (o.suboptions || []).forEach(function (e) {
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
                  }), (o.suboptions || []).forEach(function (e) {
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
                  }), t.subOptionList = o.suboptions, "close" === t.pricePlan && t.setRateNone(), t.option_typeOptions = o.type, t.optionTypeChange(t.optionFormData.option_type), (t.subOptionList || []).forEach(function (e) {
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
                  }), t.domUpdate = !1, t.group_list = o.link_age_list, t.group_list.map(function (e, i) {
                    t.$valIsNull(e.sub_son) || 10 != e.sub_son.length ? t.group_list[i].addShow = !0 : t.group_list[i].addShow = !1;
                  }), t.domUpdate = !0, setTimeout(function () {
                    t.moduleDrag();
                  }, 500)) : t.$message.error(o.msg), t.pageLoading = !1;
                case 6:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        saveEditSubmitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(i) {
              var a, o, n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (i) {
                      t.next = 4;
                      break;
                    }
                    return t.abrupt("return");
                  case 4:
                    if (e.optionId) {
                      t.next = 15;
                      break;
                    }
                    return e.optionFormData.gid = Number(e.groupId), e.btnLoading = !0, t.next = 9, Object(l["b"])(e.optionFormData);
                  case 9:
                    a = t.sent, o = a.data, 200 === o.status ? (e.optionId = o.cid, e.$router.push({
                      path: "/edit-configurable-option1",
                      query: {
                        groupId: e.groupId,
                        optionId: e.optionId,
                        pid: e.pid
                      }
                    }), e.$message.success(o.msg), e.optionFormData.addoptionname = "", e.optionFormData.addsortorder = 0, e.optionFormData.addhidden = !1, e.editConfigPage(), localStorage.removeItem("priceSubOptionList")) : e.$message.error(o.msg), e.btnLoading = !1, t.next = 35;
                    break;
                  case 15:
                    return e.optionFormData.gid = Number(e.groupId), e.optionFormData.cid = Number(e.optionId), e.optionFormData.configoptionname = e.optionFormData.option_name, e.optionFormData.configoptiontype = e.optionFormData.option_type, [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.optionFormData.option_type) ? (e.optionFormData.configqtymaximum = e.optionFormData.qty_maximum, e.optionFormData.configqtyminimum = e.optionFormData.qty_minimum) : (e.optionFormData.qty_maximum = void 0, e.optionFormData.qty_minimum = void 0), e.optionFormData.optionname = [], e.optionFormData.sortorder = [], e.optionFormData.hidden = [], e.optionFormData.qtymaximum = [], e.optionFormData.qtyminimum = [], e.optionFormData.price = [], (e.moneyTypeList || []).forEach(function (t) {
                      e.optionFormData.price[t.id] = [], (e.subOptionList || []).forEach(function (i) {
                        e.optionFormData.optionname[i.id] = i.option_name, e.optionFormData.sortorder[i.id] = i.sort_order, e.optionFormData.hidden[i.id] = i.hidden ? 1 : 0, [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.optionFormData.option_type) && (e.optionFormData.qtymaximum[i.id] = i.qty_maximum, e.optionFormData.qtyminimum[i.id] = i.qty_minimum), e.optionFormData.price[t.id][i.id] = [], (i.child || []).forEach(function (a) {
                          t.id === a.currency && a.price.concat(a.setupPrice).forEach(function (a) {
                            e.optionFormData.price[t.id][i.id][a.payTypeCode] = a.price;
                          });
                        });
                      });
                    }), e.btnLoading = !0, 1 != e.optionFormData.option_type && 2 != e.optionFormData.option_type && 3 != e.optionFormData.option_type && 5 != e.optionFormData.option_type && 12 != e.optionFormData.option_type || (e.optionFormData.unit = ""), t.next = 31, Object(l["j"])(e.$qs.stringify(e.optionFormData));
                  case 31:
                    n = t.sent, r = n.data, 200 === r.status ? (e.optionFormData.addoptionname ? e.pricePlan = "nopromo" : e.pricePlan = "close", e.$message.success(r.msg), e.optionFormData.addoptionname = "", e.optionFormData.addsortorder = 0, e.optionFormData.addhidden = !1, e.editConfigPage(), e.localConfigRatioSet(), localStorage.removeItem("priceSubOptionList")) : e.$message.error(r.msg), e.btnLoading = !1;
                  case 35:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        saveConfigOptionInfo: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var i, a, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, i = {
                    gid: Number(e.groupId),
                    option_name: e.optionFormData.option_name,
                    option_type: e.optionFormData.option_type,
                    linkage_pid: 0,
                    is_discount: 0,
                    unit: e.optionFormData.unit,
                    option_id: e.optionId ? e.optionId : 0,
                    notes: e.optionFormData.notes,
                    senior: e.optionFormData.senior
                  }, t.next = 4, Object(l["p"])(i);
                case 4:
                  a = t.sent, o = a.data, e.btnLoading = !1, 200 != o.status ? e.$message.error(o.msg) : (e.$message.success("保存成功"), e.editConfigPage());
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
