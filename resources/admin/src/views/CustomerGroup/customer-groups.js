// Baseline module 50b8 in js/CustomerGroup~31ecd969.2f2be872.js:1:193
export default function (t, e, a) {
  "use strict";

  a.r(e);
  a("b0c0");
  a("a9e3");
  a("ac1f");
  a("841c");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = a("a27e");
  function i() {
    return Object(o["a"])({
      url: "client_group"
    });
  }
  function l(t) {
    return Object(o["a"])({
      url: "client_group",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(o["a"])({
      url: "client_group/" + t.group_id,
      method: "put",
      data: t
    });
  }
  function c(t) {
    return Object(o["a"])({
      url: "client_group/" + t,
      method: "delete"
    });
  }
  function d(t, e, a, r) {
    return Object(o["a"])({
      url: "product/productgroup",
      params: {
        page: t,
        limit: e,
        group_name: a,
        order: r,
        sort: "desc"
      }
    });
  }
  function p() {
    return Object(o["a"])({
      url: "product/add_productgrouppage"
    });
  }
  function m(t) {
    return Object(o["a"])({
      url: "product/add_productgroup",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(o["a"])({
      url: "product/del_productgroup",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function h(t) {
    return Object(o["a"])({
      url: "product/edit_productgrouppage",
      params: {
        id: t
      }
    });
  }
  function f(t) {
    return Object(o["a"])({
      url: "product/edit_productgroup",
      method: "post",
      data: t
    });
  }
  function b() {
    return Object(o["a"])({
      url: "product/zklist_page"
    });
  }
  function _(t) {
    return Object(o["a"])({
      url: "product/edit_userproductgroup",
      method: "post",
      data: t
    });
  }
  var v = {
      metaInfo: {
        title: window.zjmf_cw_lang.customer_grouping_and_discounts
      },
      data: function () {
        return {
          tableLoading02: !1,
          tableLoading: !1,
          scrollWidth: 0,
          loopTdWidth: "47%",
          isFirstEdit: !1,
          isFirstAdd: !1,
          customerGroupTableData: [],
          addCustomerArray: {
            id: "",
            name: "",
            color: "",
            discounts: "",
            immunity: !1,
            splitBill: !1
          },
          addDialogVisible: !1,
          btnLoading: !1,
          search: {
            input: ""
          },
          row: {},
          isAdd: !1,
          isEdit: !1,
          addProVis: !1,
          activeName: "first",
          tableData: [],
          formData: {
            group_name: null,
            pids: []
          },
          rules: {
            group_name: [{
              required: !0,
              message: this.$lang.enter_a_group_name,
              trigger: "blur"
            }],
            pids: [{
              required: !0,
              message: this.$lang.select_a_product_set,
              trigger: "change"
            }]
          },
          pidsOptions: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          type: null,
          header: [],
          discountData: [{
            child: []
          }],
          typeOptions: [{
            label: this.$lang.no,
            value: 0
          }, {
            label: this.$lang.percentage,
            value: 1
          }, {
            label: this.$lang.fixed_amount,
            value: 2
          }]
        };
      },
      methods: {
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/661.html");
        },
        async changeTypr(discount, group) {
          if (discount.type === 1 && discount.bates >= 100) discount.bates = 100;
          const { data } = await _({
            id: discount.id,
            type: discount.type,
            bates: discount.bates === null ? 1 : discount.bates,
            products: group.products,
            user: discount.user
          });
          if (data.status === 200) this.$message.success(data.msg);
          else this.$message.error(data.msg);
          this.getDiscount();
        },
        async getDiscount() {
          const { data } = await b();
          this.discountData = data.clientsgroup;
          this.header = data.clientsgroup1;
        },
        async handleSizeChange(limit) {
          this.limit = limit;
          const { data } = await d(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.total = data.total;
          this.tableData = data.list;
        },
        async currentChange(page) {
          this.currentPage = page;
          const { data } = await d(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.total = data.total;
          this.tableData = data.list;
        },
        async editPro(row) {
          this.isEdit = true;
          this.row = row;
          const { data } = await h(row.id);
          this.pidsOptions = data.data.group;
          this.formData = data.data.spg;
          this.addProVis = true;
        },
        async delPro(row) {
          this.$confirm(this.$lang.group_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            g(row.id).then(({ data }) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return;
              }
              this.$message.success(this.$lang.group_has_been_deleted);
              this.getData();
              this.getProduct();
              this.getDiscount();
            });
          }).catch(() => {});
        },
        onOpen: function () {},
        onClose: function () {
          this.addProVis = !1, this.isAdd = !1, this.isEdit = !1, this.$refs.elForm.resetFields(), this.formData = {
            group_name: null,
            pids: []
          };
        },
        close: function () {
          this.addProVis = !1, this.$emit("update:visible", !1), this.$refs.elForm.resetFields(), this.formData = {
            group_name: null,
            pids: []
          };
        },
        handelConfirm() {
          if (this.isAdd) {
            this.$refs.elForm.validate(async valid => {
              if (!valid) return false;
              const { data } = await m(this.formData);
              const saved = data.status === 200;
              if (saved) this.$message.success(data.msg);
              else this.$message.error(data.msg);
              this.getData();
              this.getProduct();
              this.getDiscount();
              if (saved) this.onClose();
            });
          } else if (this.isEdit) {
            this.$refs.elForm.validate(async valid => {
              if (!valid) return false;
              const { data } = await f({
                id: this.row.id,
                group_name: this.formData.group_name,
                pids: this.formData.pids
              });
              const saved = data.status === 200;
              if (saved) this.$message.success(data.msg);
              else this.$message.error(data.msg);
              this.getData();
              this.getProduct();
              this.getDiscount();
              if (saved) {
                this.onClose();
                this.row = {};
              }
            });
          }
          this.getDiscount();
        },
        async addProduct() {
          this.isAdd = true;
          const { data } = await p();
          this.pidsOptions = data.data.group;
          this.addProVis = true;
        },
        async getProduct() {
          this.tableLoading02 = true;
          const { data } = await d(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.tableLoading02 = false;
          this.total = data.total;
          this.tableData = data.list;
        },
        onFirstOpen: function () {},
        addGroupVis: function () {
          this.isFirstAdd = !0, this.addDialogVisible = !0;
        },
        pickerColor: function (t) {
          this.addCustomerArray.color = t;
        },
        async getData() {
          this.tableLoading = true;
          const { data } = await i();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.tableLoading = false;
            return;
          }
          this.tableLoading = false;
          this.customerGroupTableData = data.data;
        },
        groupEdit: function (t) {
          this.idFirstEdit = !0, this.addDialogVisible = !0, this.addCustomerArray.id = t.id, this.addCustomerArray.name = t.group_name, this.addCustomerArray.color = null === t.group_colour ? "" : t.group_colour, this.addCustomerArray.discounts = null === t.discount_percent ? "" : t.discount_percent, 1 === t.susptermexempt ? this.addCustomerArray.immunity = !0 : 0 !== t.susptermexempt && null !== t.susptermexempt || (this.addCustomerArray.immunity = !1), 1 === t.separateinvoices ? this.addCustomerArray.splitBill = !0 : 0 !== t.separateinvoices && null !== t.separateinvoices || (this.addCustomerArray.splitBill = !1);
        },
        deletePrompt(row) {
          const id = row.id;
          this.$confirm(this.$lang.whether_to_delete_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await c(id);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.getData();
            this.getProduct();
            this.getDiscount();
            this.$message.success(data.msg);
          }).catch(() => {});
        },
        async addGroup(payload, formRef) {
          this.btnLoading = true;
          const { data } = await l(payload);
          if (data.status === 201) {
            this.$message({ message: this.$lang.add_group_success, type: "success" });
            this.getData();
            this.getProduct();
            this.getDiscount();
            this.addDialogVisible = false;
            this.$refs[formRef].resetFields();
          }
          this.btnLoading = false;
        },
        async eidGroup(payload, formRef) {
          this.btnLoading = true;
          const { data } = await u(payload);
          if (data.status === 203) {
            this.$message({ message: this.$lang.modify_group_success, type: "success" });
            this.getData();
            this.getProduct();
            this.getDiscount();
            this.addDialogVisible = false;
            this.$refs[formRef].resetFields();
          }
          this.btnLoading = false;
        },
        async groupAdd(formRef) {
          this.$refs[formRef].validate(valid => {
            if (!valid) return false;
            const payload = {
              group_id: this.addCustomerArray.id === "" ? undefined : this.addCustomerArray.id,
              group_name: this.addCustomerArray.name,
              group_colour: this.addCustomerArray.color,
              discount_percent: this.addCustomerArray.discounts,
              susptermexempt: this.addCustomerArray.immunity === true ? 1 : 0,
              separateinvoices: this.addCustomerArray.splitBill === true ? 1 : 0
            };
            if (this.addCustomerArray.id === "") this.addGroup(payload, formRef);
            else this.eidGroup(payload, formRef);
            this.getDiscount();
          });
        },
        cancel: function () {
          this.addDialogVisible = !1, this.isFirstEdit = !1, this.isFirstAdd = !1, this.addCustomerArray = {
            color: "",
            discounts: "",
            id: "",
            immunity: !1,
            name: "",
            splitBill: !1
          }, this.$refs.addCustomerArray.resetFields();
        },
        closed: function () {
          this.addDialogVisible = !1, this.addCustomerArray = {
            color: "",
            discounts: "",
            id: "",
            immunity: !1,
            name: "",
            splitBill: !1
          }, this.$refs.addCustomerArray.resetFields(), this.isFirstEdit = !1, this.isFirstAdd = !1;
        }
      },
      created: function () {
        this.getData(), this.getProduct(), this.getDiscount();
      },
      mounted: function () {
        var t = this;
        window.onresize = function () {
          return function () {
            t.scrollWidth = document.body.clientWidth;
          }();
        };
      },
      watch: {
        "search.input": {
          handler() {
            if (this.search.timer) clearTimeout(this.search.timer);
            this.search.timer = setTimeout(async () => {
              this.currentPage = 1;
              const { data } = await d(this.currentPage, this.limit, this.search.input);
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return;
              }
              this.tableData = data.list;
              this.total = data.total;
            }, 200);
          },
          deep: !0
        },
        scrollWidth: {
          handler: function (t, e) {
            this.loopTdWidth = t > 786 ? "50%" : "100%";
          },
          immediate: !0
        }
      }
    },
    y = v,
    $ = (a("e22a"), a("2877")),
    w = Object($["a"])(y, r, n, !1, null, "4cbdc738", null);
  e["default"] = w.exports;
}
