        editProduct: async function () {
          if (this.savedApiType !== "zjmf_api" && this.zjmfApitypeShow === "zjmf_api") {
            this.$confirm(this.$lang.financial_api_etting_confirm, this.$lang.hint, {
              confirmButtonText: this.$lang.confirm,
              cancelButtonText: this.$lang.cancel,
              type: ""
            }).then(() => {
              this.saveApi();
            }).catch(function () {});
          } else {
            this.saveApi();
          }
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
          }), this.editProductFormData.id = this.productId, this.$refs.editProductFormRef.validate(async function (valid) {
            if (!valid) return false;
            if (e.editProductFormData.pay_type === "free") e.editProductFormData.pay_ontrial_status = 0;
            if (e.editProductFormData.pay_type === "recurring" && !(
              e.tableData[0].checkedDay || e.tableData[0].checkedEight || e.tableData[0].checkedFive ||
              e.tableData[0].checkedFour || e.tableData[0].checkedHafe || e.tableData[0].checkedHour ||
              e.tableData[0].checkedMonth || e.tableData[0].checkedNine || e.tableData[0].checkedQuarter ||
              e.tableData[0].checkedSeven || e.tableData[0].checkedSix || e.tableData[0].checkedTen ||
              e.tableData[0].checkedThree || e.tableData[0].checkedTwo || e.tableData[0].checkedYear
            )) {
              e.$message.warning(e.$lang.please_enable_least_one_payment_method);
              return;
            }
            if (e.editProductFormData.pay_type === "onetime" && !e.tableData[0].checkedOne) {
              e.$message.warning(e.$lang.please_enable_least_one_payment_method);
              return;
            }
            e.editProductFormData.groupid = "";
            e.saveLoading = true;
            const payload = Object(c["a"])({}, e.editProductFormData);
            if (e.editProductFormData.api_type == "manual" || e.editProductFormData.api_type == "zjmf_api") {
              const groups = e.server_groupOptions.filter(function (group) {
                return group.id == e.editProductFormData.server_group;
              });
              payload.api_type = groups[0].type || e.editProductFormData.api_type;
            }
            const response = await Object(o["q"])(e.$qs.stringify(payload));
            if (response.data.status !== 200) {
              e.$message({message: response.data.msg, type: "error"});
            } else {
              e.$message({message: response.data.msg, type: "success"});
              e.getData();
              e.editProductFormData.addfieldname = undefined;
              e.editProductFormData.addfieldtype = undefined;
              e.editProductFormData.addcustomfielddesc = undefined;
              e.editProductFormData.addregexpr = undefined;
              e.editProductFormData.addfieldoptions = undefined;
              e.editProductFormData.addsortorder = undefined;
              e.editProductFormData.addshowdetail = 0;
              e.editProductFormData.addadminonly = 0;
              e.editProductFormData.addrequired = 0;
              e.editProductFormData.addshoworder = 0;
              e.editProductFormData.addshowinvoice = 0;
              if (e.pricePlan === "nopromo") localStorage.setItem("localProRatio", JSON.stringify({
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
              }));
              if (e.pricePlan === "year") localStorage.setItem("localProRatio", JSON.stringify({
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
              }));
              if (e.pricePlan === "large") localStorage.setItem("localProRatio", JSON.stringify({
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
              }));
              if (e.pricePlan === "rule1") localStorage.setItem("localProRatio", JSON.stringify({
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
              }));
              if (e.pricePlan === "rule2") localStorage.setItem("localProRatio", JSON.stringify({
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
              }));
              e.pricePlan = "close";
              localStorage.removeItem("priceTableData");
            }
            e.saveLoading = false;
          });
        },
