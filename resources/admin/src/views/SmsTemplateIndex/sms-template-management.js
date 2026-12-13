// Baseline module dd3a in js/SmsTemplateIndex~31ecd969.7907170b.js:1:4689
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("99af"), a("4de4"), a("4160"), a("d81d"), a("45fc"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b")),
    i = a("6770"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.sms_template
      },
      data: function () {
        return {
          shLoading: !1,
          delLoading: !1,
          updateLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "145px" : null,
          search: !1,
          typeSelect: "",
          searchIdInput: void 0,
          searchTitleInput: void 0,
          tableData: [],
          multipleSelection: [],
          delArr: [],
          test: {},
          phoneVis: !1,
          dialogVisible: !1,
          testTemp: {},
          tempRow: void 0,
          initParams: {
            sms_operator: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            order_method: "asc",
            template_id: void 0,
            title: void 0
          },
          total: 0,
          formData: {
            id: void 0,
            template_id: void 0,
            range_type: void 0,
            sms_operator: void 0,
            status: void 0,
            title: void 0,
            content: void 0,
            remark: void 0
          },
          rules: {
            template_id: [{
              required: !0,
              message: this.$lang.enter_template_id,
              trigger: "blur"
            }],
            range_type: [{
              required: !0,
              message: this.$lang.type_cannot_be_empty,
              trigger: "change"
            }],
            sms_operator: [{
              required: !0,
              message: this.$lang.select_sms_operator,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_title,
              trigger: "blur"
            }],
            content: [{
              required: !0,
              message: this.$lang.enter_content,
              trigger: "blur"
            }],
            remark: [{
              required: !0,
              message: this.$lang.enter_remarks,
              trigger: "blur"
            }],
            status: [{
              required: !0,
              message: this.$lang.select_template_status,
              trigger: "change"
            }]
          },
          range_typeOptions: [{
            label: this.$lang.domestic,
            value: 0
          }, {
            label: this.$lang.international,
            value: 1
          }],
          sms_operatorOptions: [],
          statusOptions: [],
          phoneFormData: {
            phoneVal: void 0,
            areaCode: "+86"
          },
          phoneRules: {
            phoneVal: [{
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }],
            areaCode: []
          },
          areaCodeOptions: [],
          smsOptions: [],
          smsOptionsForUpdate: [],
          btnLoading: !1,
          tableLoading: !1
        };
      },
      methods: {
        searchChange: function () {
          this.search = !this.search;
        },
        clearSearchHandleClick: function (e) {
          this.$refs[e].resetFields(), this.initParams.title = "", this.initParams.template_id = "";
        },
        async templateInit(skipStatusRefresh) {
          this.$urlUpdate(this.initParams, location.href, this.$route.query);
          this.tableLoading = true;
          const { data } = await Object(i["o"])(this.initParams);
          if (data.status !== 200) {
            this.$message.error(this.$lang.there_an_error);
            this.tableLoading = false;
            return;
          }
          data.data = Array.isArray(data.data) ? data.data : [];
          data.templates = Array.isArray(data.templates) ? data.templates : [];
          if (!data.data.length) {
            this.smsOptions = [];
            this.tableData = data.templates;
            this.total = data.total;
            this.tableLoading = false;
            this.typeSelect = "";
            (this.tableData || []).forEach(row => {
              row.loading = false;
              row.btnloading = false;
            });
            return;
          }
          data.templates.forEach(row => {
            row.loading = !skipStatusRefresh;
            row.btnloading = false;
          });
          this.smsOptions = data.data;
          this.tableData = data.templates;
          this.total = data.total;
          this.tableLoading = false;
          if (this.$valIsNull(this.typeSelect)) this.typeSelect = data.data[0].label;
          if (this.typeSelect === "smsbao") {
            (data.templates || []).forEach(row => {
              row.loading = false;
              row.btnloading = false;
            });
            return;
          }
          if (!skipStatusRefresh) {
            await Object(i["r"])({ sms_operator: this.initParams.sms_operator });
            const { data: updated } = await Object(i["o"])(this.initParams);
            (updated.templates || []).forEach(row => {
              row.loading = false;
              row.btnloading = false;
            });
            this.tableData = updated.templates;
          }
        },
        handleSizeChange: function (e) {
          window.cancel(), this.initParams.limit = e, this.templateInit();
        },
        handleCurrentChange: function (e) {
          window.cancel(), this.initParams.page = e, this.templateInit();
        },
        async radioDefault() {
          const { data } = await Object(i["k"])();
          this.typeSelect = data.msg_config.sms_operator;
          this.initParams.sms_operator = data.msg_config.sms_operator;
          this.templateInit();
        },
        handleSelectionChange: function (e) {
          this.multipleSelection = e;
          var t = [],
            a = 0;
          for (var n in this.multipleSelection) {
            var r = this.multipleSelection[n];
            t[a] = r.id, a += 1;
          }
          this.delArr = t;
        },
        async changeSupplier() {
          window.cancel();
          this.initParams.sms_operator = this.typeSelect;
          this.templateInit();
        },
        async delTemp() {
          if (this.multipleSelection.length === 0) {
            this.$message.warning(this.$lang.no_choiceoptional_module);
            return false;
          }
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.delLoading = true;
            const { data } = await Object(i["n"])(this.delArr, this.initParams.sms_operator);
            if (data.status === 200) {
              this.$message({ type: "success", message: this.$lang.delete_success });
              this.radioDefault();
            }
            this.delLoading = false;
          }).catch(() => {});
        },
        async delRowTemp(ids, operator) {
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await Object(i["n"])(ids, operator);
            if (data.status === 200) {
              this.$message({ type: "success", message: this.$lang.delete_success });
              this.radioDefault();
            }
          }).catch(() => {});
        },
        notifyAuditResult: function (message) {
          this.$notify({
            title: this.$lang.submit_audit_information,
            message: this.$createElement("span", {style: {whiteSpace: "pre-line"}}, [
              typeof message === "string" ? message.replace(/<br\s*\/?>/gi, "\n") : ""
            ])
          });
        },
        async shTemp() {
          if (this.multipleSelection.length === 0) {
            this.$message.warning(this.$lang.no_choiceoptional_module);
            return false;
          }
          const ids = this.multipleSelection.filter(row => row.status !== 2 && row.status !== 1).map(row => row.id);
          if (ids.length === 0) {
            this.$message.warning(this.$lang.no_submit_hint);
            this.templateInit();
            return false;
          }
          this.shLoading = true;
          const { data } = await Object(i["b"])(ids, this.initParams.sms_operator);
          if (data.status !== 200) this.$message({ type: "error", message: data.msg });
          this.notifyAuditResult(data.checkmsg);
          this.templateInit();
          this.shLoading = false;
        },
        async shRowTemp(row) {
          row.btnloading = true;
          const { data } = await Object(i["b"])(row.id, row.sms_operator);
          if (data.status !== 200) {
            this.$message({ type: "error", message: data.msg });
          } else {
            this.notifyAuditResult(data.checkmsg);
            this.templateInit();
          }
          row.btnloading = false;
        },
        async updateCheckStatus() {
          (this.tableData || []).forEach(row => {
            row.loading = true;
          });
          this.updateLoading = true;
          const { data } = await Object(i["r"])({ sms_operator: this.initParams.sms_operator });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.templateInit("e");
          }
          this.updateLoading = false;
        },
        toAdd: function () {
          this.$router.push({
            name: "smsCreateTemplate"
          });
        },
        async testTemplate(event, row) {
          const result = await Object(i["a"])({ sms_operator: row.sms_operator });
          if (result.data.status !== 200) {
            this.$message.error(result.data.msg);
            return;
          }
          this.areaCodeOptions = result.data.sms;
          this.tempRow = row;
          this.phoneVis = true;
        },
        async updateTemplate(event, row) {
          this.$router.push({
            path: "/sms-create-template",
            query: { id: row.id }
          });
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVisible = !1;
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVisible = !1;
        },
        handelConfirm() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) {
              this.$message.error(this.$lang.please_complete_relevant_information);
              return;
            }
            this.btnLoading = true;
            const { data } = await Object(i["s"])(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.templateInit();
            }
            this.btnLoading = false;
            this.close();
          });
        },
        phoneOnOpen: function () {},
        phoneOnClose: function () {
          this.$refs.phoneForm.resetFields(), this.phoneVis = !1;
        },
        phoneClose: function () {
          this.$emit("update:visible", !1), this.phoneVis = !1;
        },
        phoneHandelConfirm() {
          this.$refs.phoneForm.validate(async valid => {
            if (!valid) {
              this.$message.warning(this.$lang.enter_correct_phone);
              return;
            }
            this.testTemp.phone = "".concat(this.phoneFormData.areaCode).concat(this.phoneFormData.phoneVal);
            this.testTemp.id = this.tempRow.id;
            this.btnLoading = true;
            const result = await Object(i["q"])(this.testTemp);
            if (result.data.status !== 200) {
              this.$message.error(result.data.msg);
            } else {
              this.$message.success(result.data.msg);
            }
            this.btnLoading = false;
            this.close();
          });
        },
        typeChange: function (e) {
          var t = this,
            a = "国内";
          1 == e && (a = "国际"), this.smsOptions.map(function (e) {
            var n = e.sms_type.some(function (e) {
              if (e.name_zh == a) return !0;
            });
            n && t.smsOptionsForUpdate.push(e);
          });
        }
      },
      async created() {
        const search = location.href.split("searchObj")[1];
        const params = search ? this.$arrangeUrl(encodeURI(search)) : undefined;
        if (params) {
          for (const key in JSON.parse(params)) this.initParams[key] = JSON.parse(params)[key];
        }
        this.templateInit();
        this.radioDefault();
      },
      computed: {
        idEmpty: function () {
          return this.initParams.template_id;
        },
        titleEmpty: function () {
          return this.initParams.title;
        }
      },
      watch: {
        idEmpty: function (e, t) {},
        titleEmpty: function (e, t) {}
      }
    },
    o = l,
    c = (a("6fcc"), a("2877")),
    u = Object(c["a"])(o, n, r, !1, null, "2c92182e", null);
  t["default"] = u.exports;
}
