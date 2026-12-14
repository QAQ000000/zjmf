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
          var editor = this;
          this.editProductFormData.currency = [], this.tableData.forEach(function (currencyRow) {
            editor.editProductFormData.currency[currencyRow.id] = [], editor.currencyCode.forEach(function (priceKey) {
              for (var storedKey in currencyRow.currency) storedKey === priceKey && (editor.editProductFormData.currency[currencyRow.id][priceKey] = currencyRow.currency[storedKey]), "onetime" !== storedKey || "onetime" !== priceKey || currencyRow.checkedOne || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "osetupfee" !== storedKey || "osetupfee" !== priceKey || currencyRow.checkedOne || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "monthly" !== storedKey || "monthly" !== priceKey || currencyRow.checkedMonth || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "msetupfee" !== storedKey || "msetupfee" !== priceKey || currencyRow.checkedMonth || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "quarterly" !== storedKey || "quarterly" !== priceKey || currencyRow.checkedQuarter || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "qsetupfee" !== storedKey || "qsetupfee" !== priceKey || currencyRow.checkedQuarter || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "semiannually" !== storedKey || "semiannually" !== priceKey || currencyRow.checkedHafe || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "ssetupfee" !== storedKey || "ssetupfee" !== priceKey || currencyRow.checkedHafe || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "annually" !== storedKey || "annually" !== priceKey || currencyRow.checkedYear || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "asetupfee" !== storedKey || "asetupfee" !== priceKey || currencyRow.checkedYear || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "biennially" !== storedKey || "biennially" !== priceKey || currencyRow.checkedTwo || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "bsetupfee" !== storedKey || "bsetupfee" !== priceKey || currencyRow.checkedTwo || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "triennially" !== storedKey || "triennially" !== priceKey || currencyRow.checkedThree || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "tsetupfee" !== storedKey || "tsetupfee" !== priceKey || currencyRow.checkedThree || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "fourly" !== storedKey || "fourly" !== priceKey || currencyRow.checkedFour || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "foursetupfee" !== storedKey || "foursetupfee" !== priceKey || currencyRow.checkedFour || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "fively" !== storedKey || "fively" !== priceKey || currencyRow.checkedFive || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "fivesetupfee" !== storedKey || "fivesetupfee" !== priceKey || currencyRow.checkedFive || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "sixly" !== storedKey || "sixly" !== priceKey || currencyRow.checkedSix || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "sixsetupfee" !== storedKey || "sixsetupfee" !== priceKey || currencyRow.checkedSix || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "sevenly" !== storedKey || "sevenly" !== priceKey || currencyRow.checkedSeven || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "sevensetupfee" !== storedKey || "sevensetupfee" !== priceKey || currencyRow.checkedSeven || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "eightly" !== storedKey || "eightly" !== priceKey || currencyRow.checkedEight || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "eightsetupfee" !== storedKey || "eightsetupfee" !== priceKey || currencyRow.checkedEight || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "ninely" !== storedKey || "ninely" !== priceKey || currencyRow.checkedNine || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "ninesetupfee" !== storedKey || "ninesetupfee" !== priceKey || currencyRow.checkedNine || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "tenly" !== storedKey || "tenly" !== priceKey || currencyRow.checkedTen || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "tensetupfee" !== storedKey || "tensetupfee" !== priceKey || currencyRow.checkedTen || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "day" !== storedKey || "day" !== priceKey || currencyRow.checkedDay || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "dsetupfee" !== storedKey || "dsetupfee" !== priceKey || currencyRow.checkedDay || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "hour" !== storedKey || "hour" !== priceKey || currencyRow.checkedHour || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "hsetupfee" !== storedKey || "hsetupfee" !== priceKey || currencyRow.checkedHour || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0), "ontrial" !== storedKey || "ontrial" !== priceKey || editor.editProductFormData.pay_ontrial_status || (editor.editProductFormData.currency[currencyRow.id][priceKey] = -1), "ontrialfee" !== storedKey || "ontrialfee" !== priceKey || editor.editProductFormData.pay_ontrial_status || (editor.editProductFormData.currency[currencyRow.id][priceKey] = 0);
            });
          }), this.editProductFormData.customfieldname = [], this.editProductFormData.customfieldtype = [], this.editProductFormData.customfielddesc = [], this.editProductFormData.customfieldregexpr = [], this.editProductFormData.customfieldoptions = [], this.editProductFormData.customsortorder = [], this.editProductFormData.customadminonly = [], this.editProductFormData.customrequired = [], this.editProductFormData.customshoworder = [], this.editProductFormData.customshowdetail = [], this.editProductFormData.customshowinvoice = [], (this.customfields || []).forEach(function (field) {
            editor.editProductFormData.customfieldname[field.id] = field.fieldname, editor.editProductFormData.customfieldtype[field.id] = field.fieldtype, editor.editProductFormData.customfielddesc[field.id] = field.description, editor.editProductFormData.customfieldregexpr[field.id] = field.regexpr, editor.editProductFormData.customfieldoptions[field.id] = field.fieldoptions, editor.editProductFormData.customsortorder[field.id] = field.sortorder, editor.editProductFormData.customadminonly[field.id] = field.adminonly, editor.editProductFormData.customrequired[field.id] = field.required, editor.editProductFormData.customshoworder[field.id] = field.showorder, editor.editProductFormData.customshowdetail[field.id] = field.showdetail, editor.editProductFormData.customshowinvoice[field.id] = field.showinvoice;
          }), this.editProductFormData.packageconfigoption = [], (this.modulesList || []).forEach(function (moduleOption, optionIndex) {
            editor.editProductFormData.packageconfigoption[optionIndex + 1] = moduleOption.default;
          }), this.editProductFormData.id = this.productId, this.$refs.editProductFormRef.validate(async function (valid) {
            if (!valid) return false;
            if (editor.editProductFormData.pay_type === "free") editor.editProductFormData.pay_ontrial_status = 0;
            if (editor.editProductFormData.pay_type === "recurring" && !(
              editor.tableData[0].checkedDay || editor.tableData[0].checkedEight || editor.tableData[0].checkedFive ||
              editor.tableData[0].checkedFour || editor.tableData[0].checkedHafe || editor.tableData[0].checkedHour ||
              editor.tableData[0].checkedMonth || editor.tableData[0].checkedNine || editor.tableData[0].checkedQuarter ||
              editor.tableData[0].checkedSeven || editor.tableData[0].checkedSix || editor.tableData[0].checkedTen ||
              editor.tableData[0].checkedThree || editor.tableData[0].checkedTwo || editor.tableData[0].checkedYear
            )) {
              editor.$message.warning(editor.$lang.please_enable_least_one_payment_method);
              return;
            }
            if (editor.editProductFormData.pay_type === "onetime" && !editor.tableData[0].checkedOne) {
              editor.$message.warning(editor.$lang.please_enable_least_one_payment_method);
              return;
            }
            editor.editProductFormData.groupid = "";
            editor.saveLoading = true;
            const payload = mergeObjects({}, editor.editProductFormData);
            if (editor.editProductFormData.api_type == "manual" || editor.editProductFormData.api_type == "zjmf_api") {
              const groups = editor.server_groupOptions.filter(function (group) {
                return group.id == editor.editProductFormData.server_group;
              });
              payload.api_type = groups[0].type || editor.editProductFormData.api_type;
            }
            const response = await saveProductDetails(editor.$qs.stringify(payload));
            if (response.data.status !== 200) {
              editor.$message({message: response.data.msg, type: "error"});
            } else {
              editor.$message({message: response.data.msg, type: "success"});
              editor.getData();
              editor.editProductFormData.addfieldname = undefined;
              editor.editProductFormData.addfieldtype = undefined;
              editor.editProductFormData.addcustomfielddesc = undefined;
              editor.editProductFormData.addregexpr = undefined;
              editor.editProductFormData.addfieldoptions = undefined;
              editor.editProductFormData.addsortorder = undefined;
              editor.editProductFormData.addshowdetail = 0;
              editor.editProductFormData.addadminonly = 0;
              editor.editProductFormData.addrequired = 0;
              editor.editProductFormData.addshoworder = 0;
              editor.editProductFormData.addshowinvoice = 0;
              if (editor.pricePlan === "nopromo") localStorage.setItem("localProRatio", JSON.stringify({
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
              if (editor.pricePlan === "year") localStorage.setItem("localProRatio", JSON.stringify({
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
              if (editor.pricePlan === "large") localStorage.setItem("localProRatio", JSON.stringify({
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
              if (editor.pricePlan === "rule1") localStorage.setItem("localProRatio", JSON.stringify({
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
              if (editor.pricePlan === "rule2") localStorage.setItem("localProRatio", JSON.stringify({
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
              editor.pricePlan = "close";
              localStorage.removeItem("priceTableData");
            }
            editor.saveLoading = false;
          });
        },
