// Baseline module 6012c in js/orderManagementList~31ecd969.32f8c6b4.js:1:393
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("c740");
  a("b0c0");
  a("a9e3");
  a("ac1f");
  a("841c");
  a("4c53");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = __adminRender1,
    i = __adminStaticRenderFns1,
    s = a("db75"),
    u = {
      data: function () {
        var e = this,
          t = function (t, a, r) {
            a > e.diff_amount && r(new Error("可退款金额不足")), r();
          };
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          showSearchArea: !1,
          orderStatus: [],
          orderType: [],
          supplier: [],
          searchTime: [],
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          searchOptions: [{
            label: "全部",
            value: "all"
          }],
          tableList: [],
          tableLoading: !1,
          total: 0,
          DialogVisiable: !1,
          formData: {
            invoiceid: void 0,
            orderNum: void 0,
            name: void 0,
            amount: void 0,
            subtotal: void 0,
            refundReason: void 0,
            applyReason: void 0,
            agent_img: []
          },
          rules: {
            amount: [{
              required: !0,
              message: "请输入退款金额",
              trigger: "blur"
            }, {
              validator: t,
              trigger: "blur"
            }],
            refundReason: [{
              required: !0,
              message: "请输入退款原因",
              trigger: "blur"
            }],
            applyReason: [{
              required: !0,
              message: "请输入售后原因",
              trigger: "blur"
            }]
          },
          diff_amount: 0,
          DialogVisiableTwo: !1,
          btnloding: !1,
          evaluationDialogVisible: !1,
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      mounted: function () {
        this.getData(!0), this.getSearchStatus();
      },
      methods: {
        handleDelete: function () {
          this.search.id = void 0, this.search.name = void 0, this.search.order_status = void 0, this.search.order_type = void 0, this.search.amount = void 0, this.search.supplier = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.searchTime = [];
        },
        handleSearch: function () {
          for (var e in this.search) this.search[e] || (this.search[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.search.start_time = e[0] / 1e3, this.search.end_time = e[1] / 1e3) : (this.search.start_time = void 0, this.search.end_time = void 0);
        },
        async getSearchStatus() {
          const { data } = await (0, s.v)();
          if (data.status !== 200) return this.$message.error(data.msg);
          this.orderStatus = data.data.order_status;
          this.orderType = data.data.order_type;
          this.supplier = data.data.supplier;
        },
        revoke: function (e) {
          var t = this;
          this.$confirm("是否撤销申请", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(s["x"])({
              id: e.id
            }).then(function (e) {
              200 == e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
            });
          });
        },
        handleUploadRemovAgent: function (e) {
          if (200 !== e.response.status) return this.$message.error(e.msg);
          this.$delete(this.formData.agent_img, this.formData.agent_img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleUploadSuccessAgent: function (e) {
          if (200 !== e.status) return this.$message.error(e.msg);
          this.formData.agent_img.push(e.savename);
        },
        submitFormTwo() {
          const payload = {
            orderid: this.formData.orderNum,
            reason: this.formData.applyReason,
            agent_img: this.formData.agent_img
          };
          this.$refs.interventionForm.validate(async valid => {
            if (!valid) return;
            this.btnloding = true;
            const { data } = await (0, s.b)(payload);
            this.btnloding = false;
            if (data.status != 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.$refs.afterUpload.clearFiles();
            this.DialogVisiableTwo = false;
            this.getData();
          });
        },
        applyAftersale: function (e) {
          this.formData.orderNum = e.id, this.formData.name = e.name, this.DialogVisiableTwo = !0;
        },
        submitForm() {
          const payload = {
            invoiceid: this.formData.invoiceid,
            amount: this.formData.amount,
            subtotal: this.formData.subtotal,
            refund_reason: this.formData.refundReason
          };
          this.$refs.refundForm.validate(async valid => {
            if (!valid) return;
            this.btnloding = true;
            const { data } = await (0, s.o)(payload);
            this.btnloding = false;
            if (data.status != 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.DialogVisiable = false;
            this.getData();
          });
        },
        resetForm: function () {
          this.formData = {
            orderNum: "",
            name: "",
            invoiceid: void 0,
            subtotal: void 0,
            amount: void 0,
            refundReason: "",
            applyReason: ""
          }, this.diff_amount = 0, this.$valIsNull(this.evaluationForm.img) || this.$refs.afterUpload.clearFiles(), this.$refs.refundForm && this.$refs.refundForm.resetFields(), this.$refs.interventionForm && this.$refs.interventionForm.resetFields();
        },
        refund: function (e) {
          this.formData.invoiceid = e.invoiceid, this.formData.name = e.name, this.formData.amount = Number(e.sub), this.formData.subtotal = Number(e.sub), this.diff_amount = Number(e.sub), this.DialogVisiable = !0;
        },
        async getData(loadSearchOptions) {
          this.tableLoading = true;
          const { data } = await (0, s.e)(this.search);
          if (data.status !== 200) {
            this.tableLoading = false;
            this.$message.error(data.msg);
            return;
          }
          this.tableList = data.data.rows;
          this.total = data.data.count;
          this.tableLoading = false;
          if (loadSearchOptions) {
            for (const type in data.data.type) {
              if (type !== "all") this.searchOptions.push({ label: data.data.type[type], value: type });
            }
          }
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.invoiceid, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation(formRef) {
          this.$refs[formRef].validate(async valid => {
            if (!valid) return false;
            delete this.evaluationForm.supplier_username;
            const { data } = await (0, s.j)(this.evaluationForm);
            if (data.status !== 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.getData();
            this.$refs.evaluateUpload.clearFiles();
            this.evaluationDialogVisible = false;
          });
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    c = u,
    d = (a("bf7b"), a("2877")),
    m = Object(d["a"])(c, o, i, !1, null, "5ef01862", null),
    p = m.exports,
    f = __adminRender2,
    v = __adminStaticRenderFns2,
    h = {
      name: "RenewOrder",
      components: {},
      prop: {},
      data: function () {
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          evaluationDialogVisible: !1,
          showSearchArea: !1,
          tableLoading: !1,
          searchTime: [],
          formData: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          total: 0,
          tableData: [],
          supplier: [],
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      computed: {},
      methods: {
        async getData() {
          this.tableLoading = true;
          const { data } = await (0, s.q)(this.formData);
          if (data.status !== 200) return this.$message.error(data.msg);
          this.tableData = data.data.rows;
          this.total = data.data.count;
          this.tableLoading = false;
        },
        async getRenewSearchData() {
          const { data } = await (0, s.r)();
          if (data.status !== 200) return this.$message.error(data.msg);
          this.supplier = data.data.supplier;
        },
        handleCurrentChange: function (e) {
          this.formData.page = e, this.getData();
        },
        handleSizeChange: function (e) {
          this.formData.limit = e, this.getData();
        },
        searchHandeClick: function () {},
        handleSearch: function () {
          for (var e in this.formData) this.formData[e] || (this.formData[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.formData.start_time = e[0] / 1e3, this.formData.end_time = e[1] / 1e3) : (this.formData.start_time = void 0, this.formData.end_time = void 0);
        },
        handleDelete: function () {
          this.formData.id = void 0, this.formData.name = void 0, this.formData.order_status = void 0, this.formData.order_type = void 0, this.formData.amount = void 0, this.formData.supplier = void 0, this.formData.start_time = void 0, this.formData.end_time = void 0, this.searchTime = [], this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.id, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation(formRef) {
          this.$refs[formRef].validate(async valid => {
            if (!valid) return false;
            delete this.evaluationForm.supplier_username;
            const { data } = await (0, s.j)(this.evaluationForm);
            if (data.status !== 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.getData();
            this.$refs.evaluateUpload.clearFiles();
            this.evaluationDialogVisible = false;
          });
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    g = h,
    b = (a("996a"), Object(d["a"])(g, f, v, !1, null, "06b441b3", null)),
    _ = b.exports,
    w = {
      name: "Orede",
      components: {
        OrderDetail: p,
        RenewOrder: _
      },
      data: function () {
        return {
          activeName: "first"
        };
      },
      mounted: function () {},
      methods: {}
    },
    y = w,
    D = Object(d["a"])(y, r, n, !1, null, "6ba261e4", null);
  t["default"] = D.exports;
}
