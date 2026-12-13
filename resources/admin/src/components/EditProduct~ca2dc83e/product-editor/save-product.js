        editProduct: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  "zjmf_api" !== e.savedApiType && "zjmf_api" === e.zjmfApitypeShow ? e.$confirm(e.$lang.financial_api_etting_confirm, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: ""
                  }).then(function () {
                    e.saveApi();
                  }).catch(function () {}) : e.saveApi();
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveApi: function () {
          var e = this;
          this.editProductFormData.currency = [], this.tableData.forEach(function (t) {
            e.editProductFormData.currency[t.id] = [], e.currencyCode.forEach(function (r) {
              for (var c in t.currency) c === r && (e.editProductFormData.currency[t.id][r] = t.currency[c]), "onetime" !== c || "onetime" !== r || t.checkedOne || (e.editProductFormData.currency[t.id][r] = -1), "osetupfee" !== c || "osetupfee" !== r || t.checkedOne || (e.editProductFormData.currency[t.id][r] = 0), "monthly" !== c || "monthly" !== r || t.checkedMonth || (e.editProductFormData.currency[t.id][r] = -1), "msetupfee" !== c || "msetupfee" !== r || t.checkedMonth || (e.editProductFormData.currency[t.id][r] = 0), "quarterly" !== c || "quarterly" !== r || t.checkedQuarter || (e.editProductFormData.currency[t.id][r] = -1), "qsetupfee" !== c || "qsetupfee" !== r || t.checkedQuarter || (e.editProductFormData.currency[t.id][r] = 0), "semiannually" !== c || "semiannually" !== r || t.checkedHafe || (e.editProductFormData.currency[t.id][r] = -1), "ssetupfee" !== c || "ssetupfee" !== r || t.checkedHafe || (e.editProductFormData.currency[t.id][r] = 0), "annually" !== c || "annually" !== r || t.checkedYear || (e.editProductFormData.currency[t.id][r] = -1), "asetupfee" !== c || "asetupfee" !== r || t.checkedYear || (e.editProductFormData.currency[t.id][r] = 0), "biennially" !== c || "biennially" !== r || t.checkedTwo || (e.editProductFormData.currency[t.id][r] = -1), "bsetupfee" !== c || "bsetupfee" !== r || t.checkedTwo || (e.editProductFormData.currency[t.id][r] = 0), "triennially" !== c || "triennially" !== r || t.checkedThree || (e.editProductFormData.currency[t.id][r] = -1), "tsetupfee" !== c || "tsetupfee" !== r || t.checkedThree || (e.editProductFormData.currency[t.id][r] = 0), "fourly" !== c || "fourly" !== r || t.checkedFour || (e.editProductFormData.currency[t.id][r] = -1), "foursetupfee" !== c || "foursetupfee" !== r || t.checkedFour || (e.editProductFormData.currency[t.id][r] = 0), "fively" !== c || "fively" !== r || t.checkedFive || (e.editProductFormData.currency[t.id][r] = -1), "fivesetupfee" !== c || "fivesetupfee" !== r || t.checkedFive || (e.editProductFormData.currency[t.id][r] = 0), "sixly" !== c || "sixly" !== r || t.checkedSix || (e.editProductFormData.currency[t.id][r] = -1), "sixsetupfee" !== c || "sixsetupfee" !== r || t.checkedSix || (e.editProductFormData.currency[t.id][r] = 0), "sevenly" !== c || "sevenly" !== r || t.checkedSeven || (e.editProductFormData.currency[t.id][r] = -1), "sevensetupfee" !== c || "sevensetupfee" !== r || t.checkedSeven || (e.editProductFormData.currency[t.id][r] = 0), "eightly" !== c || "eightly" !== r || t.checkedEight || (e.editProductFormData.currency[t.id][r] = -1), "eightsetupfee" !== c || "eightsetupfee" !== r || t.checkedEight || (e.editProductFormData.currency[t.id][r] = 0), "ninely" !== c || "ninely" !== r || t.checkedNine || (e.editProductFormData.currency[t.id][r] = -1), "ninesetupfee" !== c || "ninesetupfee" !== r || t.checkedNine || (e.editProductFormData.currency[t.id][r] = 0), "tenly" !== c || "tenly" !== r || t.checkedTen || (e.editProductFormData.currency[t.id][r] = -1), "tensetupfee" !== c || "tensetupfee" !== r || t.checkedTen || (e.editProductFormData.currency[t.id][r] = 0), "day" !== c || "day" !== r || t.checkedDay || (e.editProductFormData.currency[t.id][r] = -1), "dsetupfee" !== c || "dsetupfee" !== r || t.checkedDay || (e.editProductFormData.currency[t.id][r] = 0), "hour" !== c || "hour" !== r || t.checkedHour || (e.editProductFormData.currency[t.id][r] = -1), "hsetupfee" !== c || "hsetupfee" !== r || t.checkedHour || (e.editProductFormData.currency[t.id][r] = 0), "ontrial" !== c || "ontrial" !== r || e.editProductFormData.pay_ontrial_status || (e.editProductFormData.currency[t.id][r] = -1), "ontrialfee" !== c || "ontrialfee" !== r || e.editProductFormData.pay_ontrial_status || (e.editProductFormData.currency[t.id][r] = 0);
            });
          }), this.editProductFormData.customfieldname = [], this.editProductFormData.customfieldtype = [], this.editProductFormData.customfielddesc = [], this.editProductFormData.customfieldregexpr = [], this.editProductFormData.customfieldoptions = [], this.editProductFormData.customsortorder = [], this.editProductFormData.customadminonly = [], this.editProductFormData.customrequired = [], this.editProductFormData.customshoworder = [], this.editProductFormData.customshowdetail = [], this.editProductFormData.customshowinvoice = [], (this.customfields || []).forEach(function (t) {
            e.editProductFormData.customfieldname[t.id] = t.fieldname, e.editProductFormData.customfieldtype[t.id] = t.fieldtype, e.editProductFormData.customfielddesc[t.id] = t.description, e.editProductFormData.customfieldregexpr[t.id] = t.regexpr, e.editProductFormData.customfieldoptions[t.id] = t.fieldoptions, e.editProductFormData.customsortorder[t.id] = t.sortorder, e.editProductFormData.customadminonly[t.id] = t.adminonly, e.editProductFormData.customrequired[t.id] = t.required, e.editProductFormData.customshoworder[t.id] = t.showorder, e.editProductFormData.customshowdetail[t.id] = t.showdetail, e.editProductFormData.customshowinvoice[t.id] = t.showinvoice;
          }), this.editProductFormData.packageconfigoption = [], (this.modulesList || []).forEach(function (t, r) {
            e.editProductFormData.packageconfigoption[r + 1] = t.default;
          }), this.editProductFormData.id = this.productId, this.$refs.editProductFormRef.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 19;
                      break;
                    }
                    if ("free" === e.editProductFormData.pay_type && (e.editProductFormData.pay_ontrial_status = 0), "recurring" !== e.editProductFormData.pay_type || e.tableData[0].checkedDay || e.tableData[0].checkedEight || e.tableData[0].checkedFive || e.tableData[0].checkedFour || e.tableData[0].checkedHafe || e.tableData[0].checkedHour || e.tableData[0].checkedMonth || e.tableData[0].checkedNine || e.tableData[0].checkedQuarter || e.tableData[0].checkedSeven || e.tableData[0].checkedSix || e.tableData[0].checkedTen || e.tableData[0].checkedThree || e.tableData[0].checkedTwo || e.tableData[0].checkedYear) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.warning(e.$lang.please_enable_least_one_payment_method), t.abrupt("return");
                  case 5:
                    if ("onetime" !== e.editProductFormData.pay_type || e.tableData[0].checkedOne) {
                      t.next = 8;
                      break;
                    }
                    return e.$message.warning(e.$lang.please_enable_least_one_payment_method), t.abrupt("return");
                  case 8:
                    return e.editProductFormData.groupid = "", e.saveLoading = !0, a = Object(c["a"])({}, e.editProductFormData), "manual" != e.editProductFormData.api_type && "zjmf_api" != e.editProductFormData.api_type || (n = e.server_groupOptions.filter(function (t) {
                      return t.id == e.editProductFormData.server_group;
                    }), a.api_type = n[0].type || e.editProductFormData.api_type), t.next = 14, Object(o["q"])(e.$qs.stringify(a));
                  case 14:
                    i = t.sent, 200 !== i.data.status ? e.$message({
                      message: i.data.msg,
                      type: "error"
                    }) : (e.$message({
                      message: i.data.msg,
                      type: "success"
                    }), e.getData(), e.editProductFormData.addfieldname = void 0, e.editProductFormData.addfieldtype = void 0, e.editProductFormData.addcustomfielddesc = void 0, e.editProductFormData.addregexpr = void 0, e.editProductFormData.addfieldoptions = void 0, e.editProductFormData.addsortorder = void 0, e.editProductFormData.addshowdetail = 0, e.editProductFormData.addadminonly = 0, e.editProductFormData.addrequired = 0, e.editProductFormData.addshoworder = 0, e.editProductFormData.addshowinvoice = 0, "nopromo" === e.pricePlan && localStorage.setItem("localProRatio", JSON.stringify({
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
                    })), "year" === e.pricePlan && localStorage.setItem("localProRatio", JSON.stringify({
                      monthly: 1,
                      quarterly: 3,
                      semiannually: 6,
                      annually: 10,
                      biennially: 20,
                      triennially: 30,
                      fourly: 40,
                      fively: 50,
                      sixly: 60,
                      sevenly: 70,
                      eightly: 80,
                      ninely: 90,
                      tenly: 100
                    })), "large" === e.pricePlan && localStorage.setItem("localProRatio", JSON.stringify({
                      monthly: 1,
                      quarterly: 2.7,
                      semiannually: 5.1,
                      annually: 8.4,
                      biennially: 14.4,
                      triennially: 18,
                      fourly: 24,
                      fively: 30,
                      sixly: 36,
                      sevenly: 42,
                      eightly: 48,
                      ninely: 54,
                      tenly: 60
                    })), "rule1" === e.pricePlan && localStorage.setItem("localProRatio", JSON.stringify({
                      monthly: 1,
                      quarterly: 3,
                      semiannually: 4.8,
                      annually: 9,
                      biennially: 16.8,
                      triennially: 21.6,
                      fourly: 0,
                      fively: 0,
                      sixly: 0,
                      sevenly: 0,
                      eightly: 0,
                      ninely: 0,
                      tenly: 0
                    })), "rule2" === e.pricePlan && localStorage.setItem("localProRatio", JSON.stringify({
                      monthly: 1,
                      quarterly: 2.7,
                      semiannually: 5.1,
                      annually: 9.6,
                      biennially: 18,
                      triennially: 0,
                      fourly: 0,
                      fively: 0,
                      sixly: 0,
                      sevenly: 0,
                      eightly: 0,
                      ninely: 0,
                      tenly: 0
                    })), e.pricePlan = "close", localStorage.removeItem("priceTableData")), e.saveLoading = !1, t.next = 20;
                    break;
                  case 19:
                    return t.abrupt("return", !1);
                  case 20:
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
