// Baseline module c9e0 in js/BusinessStatement~31ecd969.8107ebee.js:1:3555
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("4160");
  a("b0c0");
  a("a9e3");
  a("d3b7");
  a("ac1f");
  a("25f0");
  a("841c");
  a("1276");
  a("159b");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = a("af9c"),
    i = a("19d6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.deal_flow
      },
      filters: {
        typeFilter: function (e) {
          switch (e) {
            case "recharge":
              return "充值";
            case "host":
              return "产品";
            case "renew":
              return "续费";
            case "all":
              return "全部";
            case "combine":
              return "合并账单";
          }
        }
      },
      data: function () {
        return {
          price: "",
          flowloading: !1,
          searchArea: !1,
          flowArea: !1,
          tableLoading02: !1,
          tableLoading: !1,
          saleOptions: [],
          activeName: "",
          tableData: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          temp: {},
          dialogVisible: !1,
          summary: [],
          search: {
            username: "",
            sale_id: "",
            uid: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            show: void 0,
            description: void 0,
            trans_id: void 0,
            start_time: void 0,
            end_time: void 0,
            amount: void 0,
            gateway: void 0,
            type: ""
          },
          showOptions: [{
            label: this.$lang.payment_has_been_received,
            value: "amount_in"
          }, {
            label: this.$lang.payment_has_been_sent,
            value: "amount_out"
          }],
          paymentOptions: [],
          addformData: {
            refund: 0,
            uid: void 0,
            pay_time: null,
            description: void 0,
            trans_id: void 0,
            invoice_id: void 0,
            gateway: void 0,
            amount_in: 0,
            amount_out: 0,
            fees: 0,
            currency: void 0
          },
          addrules: {
            uid: [{
              required: !0,
              message: this.$lang.select_the_associated_user,
              trigger: "change"
            }],
            pay_time: [{
              required: !0,
              message: this.$lang.select_time,
              trigger: "change"
            }],
            description: [{
              required: !0,
              message: this.$lang.enter_describe,
              trigger: "change"
            }],
            trans_id: [],
            invoice_id: [],
            gateway: [],
            amount_in: [],
            amount_out: [],
            currency: [],
            fees: []
          },
          uidOptions: [],
          invoiceOptions: [],
          gatewayOptions: [],
          currencyOptions: [],
          editformData: {
            id: void 0,
            currency: 1,
            gateway: void 0,
            pay_time: null,
            amount_in: void 0,
            amount_out: void 0,
            fees: void 0,
            invoice_id: void 0
          },
          editrules: {
            id: [{
              required: !0,
              message: this.$lang.enter_running_water_id,
              trigger: "blur"
            }],
            currency: [],
            gateway: [],
            pay_time: [],
            amount_in: [],
            amount_out: [],
            fees: [],
            invoice_id: []
          },
          gatewayDiaOptions: [],
          btnLoading: !1,
          typeTabActive: "",
          typeOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.recharge,
            value: "recharge"
          }, {
            label: this.$lang.product,
            value: "host"
          }, {
            label: this.$lang.renew,
            value: "renew"
          }]
        };
      },
      methods: {
        tabsSearch: function (e) {
          window.cancel(), this.search.type = e.name, this.getTableData();
        },
        changeSearchArea: function () {
          this.flowArea = !1, this.searchArea = !this.searchArea;
        },
        changeFlowArea: async function () {
          this.flowloading = true;
          await this.handleClick();
          this.searchArea = false;
          this.flowArea = !this.flowArea;
          this.flowloading = false;
        },
        clearUid: function () {
          this.addformData.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.addformData.username = e.username, this.addformData.uid = e.id);
        },
        querySearchAsync: async function (query, callback) {
          const {data} = await Object(s["f"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        getTableData: async function () {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          this.tableLoading = true;
          this.activeName = "";
          this.btnLoading = true;
          this.tableLoading02 = true;
          const {data} = await Object(i["g"])(this.search);
          if (data.status !== 200) {
            this.$message.error(this.$lang.request_failed);
            return false;
          }
          this.tableData = data.data;
          this.total = data.page.total;
          this.summary = this.objToArr(data.count);
          this.price = data.amount_in_totals;
          this.btnLoading = false;
          this.tableLoading = false;
          this.tableLoading02 = false;
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "AESC" : this.search.sort = "DESC", this.getTableData();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        getPaymentData: async function () {
          const {data} = await Object(i["f"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.paymentOptions = data.gateway;
          this.saleOptions = data.salelist;
        },
        handleClick: async function () {
          const {data} = await Object(i["e"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.gatewayOptions = data.data.gateways;
          this.currencyOptions = data.data.currency;
          this.addformData.currency = this.currencyOptions.length ? this.currencyOptions[0].code : void 0;
          this.addformData.pay_time = Number(new Date().getTime().toString().substr(0, 10) + "000");
        },
        userSelectChange: function (e) {
          var t = this;
          (this.uidOptions || []).forEach(function (a) {
            a.id === e && (t.invoiceOptions = a.invoices);
          });
        },
        handleDelete: async function (row) {
          this.$confirm(this.$lang.delete_flow_record_hint, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            Object(i["b"])(row.id).then(({data}) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
              } else {
                this.$message.success(this.$lang.stream_has_been_deleted);
                this.getTableData();
              }
            });
          }).catch(function () {});
        },
        editStatement: async function (row) {
          this.dialogVisible = true;
          this.editformData.id = row.id;
          const response = await Object(i["c"])(row.id);
          this.gatewayDiaOptions = response.data.gateway;
          this.invoiceOptions = response.data.invoices;
          const list = response.data.list;
          list.pay_time = list.pay_time ? 1e3 * list.pay_time : new Date().getTime();
          this.editformData = list;
        },
        resetSearchForm: function () {
          this.$refs.elForm.resetFields(), this.search.show = void 0;
        },
        addSubmitForm: function () {
          this.$refs.addForm.validate(async valid => {
            if (!valid) return false;
            if (!this.addformData.uid) {
              this.$message.error(this.$lang.enter_associated_user);
              return;
            }
            this.btnLoading = true;
            const {data} = await Object(i["a"])(this.addformData);
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getTableData();
              this.$refs.addForm.resetFields();
              Object.assign(this.addformData, this.$options.data().addformData);
              this.$nextTick(() => {
                this.$refs.addForm.clearValidate();
                this.addformData.username = "";
              });
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.addForm.resetFields();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getTableData();
        },
        currentChange: function (e) {
          this.getTableData();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.editForm.resetFields(), this.dialogVisible = !1;
        },
        close: function () {
          this.dialogVisible = !1, this.$emit("update:visible", !1);
        },
        handelConfirm: async function () {
          this.$refs.editForm.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const {data} = await Object(i["d"])(this.editformData.id, this.editformData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.close();
              this.$message.success(data.msg);
              this.summary = [];
              this.getTableData();
            }
            this.btnLoading = false;
          });
        },
        objToArr: function (e) {
          var t = [];
          for (var a in e) {
            var r = {
              code: a,
              info: e[a]
            };
            t.push(r);
          }
          return t;
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getPaymentData(), this.getTableData();
      }
    },
    c = o,
    u = (a("10c2"), a("2877")),
    d = Object(u["a"])(c, r, n, !1, null, "4b621598", null);
  t["default"] = d.exports;
}
