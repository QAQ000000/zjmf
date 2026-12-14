  requireModule.r(exports);
  requireModule("c740");
  requireModule("b0c0");
  requireModule("a9e3");
  requireModule("ac1f");
  requireModule("841c");
  requireModule("4c53");
  const {
    v: loadOrderFilters, x: revokeAfterSale, b: requestAfterSale, o: requestRefund, e: loadOrders,
    j: submitEvaluation, q: loadRenewals, r: loadRenewalFilters
  } = requireModule("db75");
  function showQueryError() {
    this.$message.error(this.$lang?.request_failed || "请求失败，请重试");
  }
  function pagination(queryKey, resetToFirstPage) {
    return {
      computed: {
        paginationQuery() {
          return this[queryKey];
        },
        paginationClass() {
          return resetToFirstPage ? "" : "mt-10";
        },
        paginationDisabled() {
          return !resetToFirstPage && this.tableLoading;
        }
      },
      methods: {
        syncPaginationPage(page) {
          if (resetToFirstPage) this[queryKey].page = page;
        },
        syncPaginationSize(limit) {
          if (resetToFirstPage) this[queryKey].limit = limit;
        },
        changePaginationPage(page) {
          this[queryKey].page = page;
          this.getData();
        },
        changePaginationSize(limit) {
          this[queryKey].limit = limit;
          if (resetToFirstPage) this[queryKey].page = 1;
          this.getData();
        }
      }
    };
  }
  const orderList = {
      mixins: [pagination("search", true)],
      data: function () {
        const validateRefundAmount = (_rule, amount, callback) => {
          if (amount > this.diff_amount) callback(new Error("可退款金额不足"));
          callback();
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
          searchOptionsLoaded: false,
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
              validator: validateRefundAmount,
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
        this.getData(), this.getSearchStatus();
      },
      beforeDestroy() {
        cancelLatestQueries(this);
      },
      methods: {
        handleDelete: function () {
          this.search.id = void 0, this.search.name = void 0, this.search.order_status = void 0, this.search.order_type = void 0, this.search.amount = void 0, this.search.supplier = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.searchTime = [];
        },
        handleSearch: function () {
          for (const field in this.search) {
            if (!this.search[field]) this.search[field] = undefined;
          }
          this.getData();
        },
        dateSelectChange(dateRange) {
          dateRange ? (this.search.start_time = dateRange[0] / 1e3, this.search.end_time = dateRange[1] / 1e3) : (this.search.start_time = void 0, this.search.end_time = void 0);
        },
        getSearchStatus() {
          return runLatestQuery(this, "filters", loadOrderFilters, {
            error: showQueryError.bind(this),
            success: ({data}) => {
              if (data.status !== 200) return this.$message.error(data.msg);
              this.orderStatus = data.data.order_status;
              this.orderType = data.data.order_type;
              this.supplier = data.data.supplier;
            }
          });
        },
        revoke(order) {
          this.$confirm("是否撤销申请", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            revokeAfterSale({ id: order.id }).then(({ data }) => {
              if (data.status == 200) {
                this.$message.success(data.msg);
                this.getData();
              } else {
                this.$message.error(data.msg);
              }
            });
          });
        },
        handleUploadRemovAgent(file) {
          if (200 !== file.response.status) return this.$message.error(file.msg);
          this.$delete(this.formData.agent_img, this.formData.agent_img.findIndex(function (imageName) {
            return imageName == file.response.savename;
          }));
        },
        handleUploadSuccessAgent(response) {
          if (200 !== response.status) return this.$message.error(response.msg);
          this.formData.agent_img.push(response.savename);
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
            const { data } = await requestAfterSale(payload);
            this.btnloding = false;
            if (data.status != 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.$refs.afterUpload.clearFiles();
            this.DialogVisiableTwo = false;
            this.getData();
          });
        },
        applyAftersale(order) {
          this.formData.orderNum = order.id, this.formData.name = order.name, this.DialogVisiableTwo = !0;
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
            const { data } = await requestRefund(payload);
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
        refund(order) {
          this.formData.invoiceid = order.invoiceid, this.formData.name = order.name, this.formData.amount = Number(order.sub), this.formData.subtotal = Number(order.sub), this.diff_amount = Number(order.sub), this.DialogVisiable = !0;
        },
        getData() {
          const query = {...this.search};
          return runLatestQuery(this, "list", signal => loadOrders(query, signal), {
            loading: active => { this.tableLoading = active; },
            error: showQueryError.bind(this),
            success: ({data}) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return;
              }
              this.tableList = data.data.rows;
              this.total = data.data.count;
              if (!this.searchOptionsLoaded && data.data.type) {
                for (const type in data.data.type) {
                  if (type !== "all") this.searchOptions.push({ label: data.data.type[type], value: type });
                }
                this.searchOptionsLoaded = true;
              }
            }
          });
        },
        handleIsEvaluation(order) {
          this.evaluationForm.id = order.invoiceid, this.evaluationForm.supplier_username = order.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate(response) {
          if (200 !== response.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(response.savename);
        },
        handleUploadRemovEvaluate(file) {
          if (200 !== file.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (imageName) {
            return imageName == file.response.savename;
          }));
        },
        handleEvaluation(formRef) {
          this.$refs[formRef].validate(async valid => {
            if (!valid) return false;
            delete this.evaluationForm.supplier_username;
            const { data } = await submitEvaluation(this.evaluationForm);
            if (data.status !== 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.getData();
            this.$refs.evaluateUpload.clearFiles();
            this.evaluationDialogVisible = false;
          });
        },
        handleEvaluateDialogVisibleClosed(formRef) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[formRef].resetFields();
        }
      }
    };
  requireModule("bf7b");
  const { a: normalizeComponent } = requireModule("2877");
  const orders = normalizeComponent(orderList, __adminRender1, __adminStaticRenderFns1, !1, null, "5ef01862", null).exports;
  const renewalList = {
      mixins: [pagination("formData", false)],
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
      beforeDestroy() {
        cancelLatestQueries(this);
      },
      methods: {
        getData() {
          const query = {...this.formData};
          return runLatestQuery(this, "list", signal => loadRenewals(query, signal), {
            loading: active => { this.tableLoading = active; },
            error: showQueryError.bind(this),
            success: ({data}) => {
              if (data.status !== 200) return this.$message.error(data.msg);
              this.tableData = data.data.rows;
              this.total = data.data.count;
            }
          });
        },
        getRenewSearchData() {
          return runLatestQuery(this, "filters", loadRenewalFilters, {
            error: showQueryError.bind(this),
            success: ({data}) => {
              if (data.status !== 200) return this.$message.error(data.msg);
              this.supplier = data.data.supplier;
            }
          });
        },
        searchHandeClick: function () {},
        handleSearch: function () {
          for (const field in this.formData) {
            if (!this.formData[field]) this.formData[field] = undefined;
          }
          this.getData();
        },
        dateSelectChange(dateRange) {
          dateRange ? (this.formData.start_time = dateRange[0] / 1e3, this.formData.end_time = dateRange[1] / 1e3) : (this.formData.start_time = void 0, this.formData.end_time = void 0);
        },
        handleDelete: function () {
          this.formData.id = void 0, this.formData.name = void 0, this.formData.order_status = void 0, this.formData.order_type = void 0, this.formData.amount = void 0, this.formData.supplier = void 0, this.formData.start_time = void 0, this.formData.end_time = void 0, this.searchTime = [], this.getData();
        },
        handleIsEvaluation(order) {
          this.evaluationForm.id = order.id, this.evaluationForm.supplier_username = order.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate(response) {
          if (200 !== response.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(response.savename);
        },
        handleUploadRemovEvaluate(file) {
          if (200 !== file.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (imageName) {
            return imageName == file.response.savename;
          }));
        },
        handleEvaluation(formRef) {
          this.$refs[formRef].validate(async valid => {
            if (!valid) return false;
            delete this.evaluationForm.supplier_username;
            const { data } = await submitEvaluation(this.evaluationForm);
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
    };
  requireModule("996a");
  const renewals = normalizeComponent(renewalList, __adminRender2, __adminStaticRenderFns2, !1, null, "06b441b3", null).exports;
  const orderTabs = {
      name: "Orede",
      components: {
        OrderDetail: orders,
        RenewOrder: renewals
      },
      data: function () {
        return {
          activeName: "first"
        };
      },
      mounted: function () {},
      methods: {}
    };
  exports.default = normalizeComponent(orderTabs, __adminRender0, __adminStaticRenderFns0, !1, null, "6ba261e4", null).exports;
}
