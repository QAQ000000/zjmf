      changeConfigItem: function (e, t, a) {
        var r = this;
        a.option_value < a.qty_minimum && a.option_value !== a.qty && this.$nextTick(function () {
          r.$set(a, "option_value", a.qty_minimum);
        }), this.applyInterfaceDis = !1;
      },
      proSelectChange: function () {
        this.$router.push({
          query: v()(this.$route.query, {
            id: this.id,
            hid: this.hid
          })
        });
      },
      getData: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r, requestHost = e.hid;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (!e.hostTaskActive(requestHost)) return t.abrupt("return");
                return e.id = e.$route.query.id, e.dataLoading = !0, t.next = 4, Object(m["e"])(e.id, e.hid);
              case 4:
                if (!e.hostTaskActive(requestHost)) return t.abrupt("return");
                a = t.sent, r = a.data, 200 !== r.status ? (e.hasProduct = !1, e.noProductMsg = r.msg) : (e.info_msg = r.data.info_msg, e.hasProduct = !0, e.passwordRules = r.data.product.password ? JSON.parse(r.data.product.password).rule : {}, e.billingcycleOptions = r.data.billing_cycle, e.domainstatusOptions = r.data.domain_status_list, e.customList = r.data.custom_field, e.customForm = e.getCustomData(r.data.custom_field_value), e.formData.domainstatus = r.data.host_data.domainstatus, e.manualInfo = r.data.manual, e.isManual = "manual" === r.data.product.api_type, e.manualProductId = r.data.host_data.upper_reaches_res, e.proPending = r.data.host_data.domainstatus, e.proColor = r.data.host_data.domainstatus, r.data.module_power_status && e.getStatus(), e.formData.payment = r.data.host_data.payment, e.formData.assignedips = "", (r.data.host_data.assignedips || []).forEach(function (t, a) {
                  a !== r.data.host_data.assignedips.length - 1 ? e.formData.assignedips += t + "," : e.formData.assignedips += t;
                }), e.formData.billingcycle = r.data.host_data.billingcycle, e.cycleInit = r.data.host_data.billingcycle, "ontrial" !== r.data.host_data.billingcycle && "onetime" !== r.data.host_data.billingcycle && "free" !== r.data.host_data.billingcycle ? e.renewShow = !0 : e.renewShow = !1, e.formData.productid = r.data.host_data.productid, e.formData.regdate = 1e3 * r.data.host_data.regdate, e.formData.firstpaymentamount = r.data.host_data.firstpaymentamount, e.formData.serverid = r.data.host_data.serverid, e.formData.dedicatedip = r.data.host_data.dedicatedip, e.formData.amount = r.data.host_data.amount, e.formData.nextduedate = 1e3 * r.data.host_data.nextduedate, e.formData.termination_date = 1e3 * r.data.host_data.termination_date, e.formData.promoid = r.data.host_data.promoid ? r.data.host_data.promoid : void 0, e.regdateCus = 1e3 * r.data.host_data.regdate, e.nextduedateCus = 1e3 * r.data.host_data.nextduedate, e.formData.nextinvoicedate = 1e3 * r.data.host_data.nextinvoicedate, e.formData.create_time = 1e3 * r.data.host_data.create_time, e.formData.domain = r.data.host_data.domain, e.formData.initiative_renew = r.data.host_data.initiative_renew, "onetime" != r.data.host_data.billingcycle && "free" != r.data.host_data.billingcycle || (e.formData.initiative_renew = !1, e.autoXfDis = !0), e.formData.ns1 = r.data.host_data.ns1, e.formData.ns2 = r.data.host_data.ns2, e.dcim = r.data.dcim, e.dcimId = r.data.host_data.dcimid || e.$lang.no, e.productType = r.data.host_data.product_type, e.hid && "dcim" === r.data.host_data.product_type && 0 !== r.data.host_data.dcimid && "bms" !== r.data.product.config_option1 && (e.getPowerStatus(), e.initPageProgress()), e.svg = r.data.host_data.svg, e.os = r.data.host_data.os, e.formData.notes = r.data.host_data.notes, (r.data.host_list || []).forEach(function (e) {
                  e.dedicatedip && (e.name = e.name + "(" + e.dedicatedip + ")");
                }), e.hid = r.data.hostid, (r.data.host_list || []).forEach(function (t) {
                  r.data.hostid === t.id && (e.proColor = t.domainstatus.name);
                }), e.formData.hostid = r.data.hostid, e.formData.orderid = r.data.host_data.orderid, e.formData.username = r.data.host_data.username, e.formData.password = r.data.host_data.password, e.formData.port = r.data.host_data.port || void 0, e.formData.remark = r.data.host_data.remark, e.serverOptions = r.data.server_list, (r.data.config_array || []).forEach(function (t) {
                  if (1 === t.option_type || 2 === t.option_type || 3 === t.option_type || 6 === t.option_type || 8 === t.option_type || 10 === t.option_type || 13 === t.option_type) (r.data.host_option_config || []).forEach(function (e) {
                    t.id === e.configid && (t.option_value = e.optionid);
                  });else if ([4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(t.option_type)) (r.data.host_option_config || []).forEach(function (e) {
                    t.id === e.configid && (t.option_value = e.qty, t.qty = e.qty);
                  });else if (5 === t.option_type || 12 === t.option_type) {
                    var a = [],
                      n = function (e) {
                        var r = [];
                        5 === t.option_type ? ((t.sub[e].child || []).forEach(function (e) {
                          r.push({
                            label: e.show_pricing,
                            value: e.id
                          });
                        }), a.push({
                          label: e,
                          value: e,
                          icon: t.sub[e].ico_url,
                          children: r
                        })) : ((t.sub[e].area || []).forEach(function (e) {
                          r.push({
                            label: e.area_zh || "默认节点",
                            value: e.id
                          });
                        }), a.push({
                          label: t.sub[e].option_name,
                          value: t.sub[e].country_code,
                          icon: t.sub[e].ico_url,
                          children: r
                        }));
                      };
                    for (var s in t.sub) n(s);
                    t.sub = a, 5 === t.option_type && (e.osArr = t.sub, t.sub.length && t.sub[0].children.length && (e.osReinstallFrom.osSelected = [t.sub[0].value, t.sub[0].children[0].value])), t.option_value = [], (r.data.host_option_config || []).forEach(function (e) {
                      (t.sub || []).forEach(function (a) {
                        var r = a.children.map(function (e) {
                          return e.value;
                        });
                        r.includes(e.optionid) && (t.option_value.push(a.value), t.option_value.push(e.optionid));
                      });
                    });
                  } else 12 === t.option_type || 20 === t.option_type && (t.option_value = r.data.host_option_config.filter(function (e) {
                    return e.configid == t.id;
                  })[0].optionid, (t.son || []).forEach(function (e) {
                    e.option_value = r.data.host_option_config.filter(function (t) {
                      return t.configid == e.id;
                    })[0].optionid;
                  }));
                }), e.configArray = r.data.config_array, e.reInstallOsInfo = r.data, (r.data.module_button || []).forEach(function (e) {
                  e.loading = !1;
                }), e.module_buttons = r.data.module_button, -1 !== r.data.host_data.os_url.toLowerCase().indexOf("windows") ? e.osSvg = 1 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("centos") ? e.osSvg = 2 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("ubuntu") ? e.osSvg = 3 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("debian") ? e.osSvg = 4 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("esxi") ? e.osSvg = 5 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("xenserver") ? e.osSvg = 6 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("freebsd") ? e.osSvg = 7 : -1 !== r.data.host_data.os_url.toLowerCase().indexOf("fedora") ? e.osSvg = 8 : "none" === r.data.host_data.os_url ? e.osSvg = 0 : e.osSvg = 9, e.search.group = r.data.dcim ? r.data.dcim.server_group : void 0, e.product = r.data.product, e.zjmf_api = r.data.zjmf_api, e.upstream_host = r.data.upstream_host, e.formData.upstream_cost = r.data.upstream_host ? r.data.upstream_host.amount : void 0, e.pageData = r.data, parseFloat(r.data.credit) <= 0 && (e.renewUseCredit = 2), "dcim_client" === r.data.host_data.upper_reaches_control_mode && (e.getDcimProgress(), e.loopStatus())), e.dataLoading = !1;
              case 8:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      loopStatus: function () {
        if (!this.hostTaskActive()) return;
        var e = this;
        clearInterval(this.reinstallTimer), this.reinstallTimer = setInterval(function () {
          e.getDcimProgress();
        }, 1e4);
      },
      ipFormatTooltip: function (e) {
        var t = String(e.option_value);
        return (this.configArray || []).forEach(function (a) {
          a.option_type === e.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e.option_value && a.qty_maximum >= e.option_value && (t = a.show_pricing);
          });
        }), t;
      },
      cpuFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          7 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      memFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          9 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      bwFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          11 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      diskFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          14 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      getCustomOption: function (e) {
        if ("" === e) return [];
        var t = e.split(",");
        return t;
      },
      submitForm: function () {
        var e = this;
        this.formData.configoption = [], this.configArray.forEach(function (t) {
          5 === t.option_type || 12 === t.option_type ? e.formData.configoption[t.id] = t.option_value[1] : 20 == t.option_type ? (e.formData.configoption[t.id] = t.option_value, t.son && t.son.forEach(function (t) {
            e.formData.configoption[t.id] = t.option_value;
          })) : e.formData.configoption[t.id] = t.option_value;
        }), this.formData.custom = [], this.customList.forEach(function (t) {
          e.formData.custom[t.id] = e.customForm[t.id];
        }), this.$refs.elForm.validate(function () {
          var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (a) {
                    t.next = 2;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 2:
                  return e.formData.regdate = e.regdateCus, e.formData.nextduedate = e.nextduedateCus, "dcimcloud" !== e.productType && "dcim" !== e.productType && "zjmf_api" !== e.product.api_type || (e.formData.dcimid = e.dcimId), r = e.$qs.stringify(e.formData), t.next = 8, Object(m["h"])(r);
                case 8:
                  n = t.sent, 200 !== n.data.status ? e.$message.error(n.data.msg) : (e.getData(), e.$message.success(n.data.msg));
                case 10:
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
      cancel: function () {
        this.$router.push({
          name: "abstract",
          query: {
            id: this.id
          }
        });
      },
      getCustomData: function (e) {
        if (e === {}) return {};
        var t = {};
        for (var a in e) t[a] = e[a];
        return t;
      },
