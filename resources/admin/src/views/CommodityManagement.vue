<script>
// Baseline module 29d6 in js/commodityManagement~31ecd969.d223acdd.js:1:460
// Render 0 provenance: Recompiled render differs from baseline at component.render[3][1].elements[3][4]
export default function (t, e, r) {
  "use strict";

  r.r(e);
  // @include ./commodity-management/commodity-list-and-profit-render.js
        // @include ./commodity-management/new-group-render.js
    a = [],
    o = (r("4160"), r("b0c0"), r("ac1f"), r("841c"), r("159b")),
    u = r("2118"),
    i = r("db75"),
    s = r("f421"),
    c = r("6a8e"),
    l = {
      data: function () {
        return {
          search: {
            keywords: ""
          },
          id: "",
          tableList: [],
          tableLoading: !1,
          expandRows: [],
          DialogVisiable: !1,
          formData: {
            name: "qweqwe",
            profit: "",
            name2: ""
          },
          rules: {
            profit: [{
              required: !0,
              message: this.$lang.please_enter_the_percentage_of_profit,
              trigger: "blur"
            }, {
              pattern: /^([1-9]|[1-9]\d|100)$/,
              message: this.$lang.number1_100_tips
            }],
            name2: [{
              required: !0,
              message: "请输入本地商品名称",
              trigger: "blur"
            }]
          },
          btnloding: !1,
          agentTableList: [{
            name: 11,
            name2: 22,
            input: !1,
            loading: !1
          }],
          createType: "1",
          addGroupDialogVisible: !1,
          btnLoading: !1,
          addGroupForm: {
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            is_resource: 1,
            id: void 0,
            gid: void 0,
            alias: "",
            zjmf_api_id: void 0,
            zjfm_api_id: void 0
          },
          addGroupRules: {
            gid: [{
              required: !0,
              message: "请选择一级分组",
              trigger: "change"
            }],
            name: [{
              required: !0,
              message: "请输入商品名称",
              trigger: "blur"
            }]
          },
          bmVerifyLoding: !1,
          isUsed: null,
          resourceFirstGroups: [],
          cart_themes: [],
          resource: void 0
        };
      },
      computed: {
        getUrl: function () {
          return window.location.origin + "/buy/";
        }
      },
      mounted: function () {
        this.getlist();
      },
      methods: {
        async getGroupDialogData() {
          const {data} = await Object(s["w"])();
          if (data.status !== 200) return this.$message.error(data.msg);
          this.resourceFirstGroups = data.data.resourceFirstGroups;
          this.cart_themes = data.data.cart_themes;
          this.resource = data.data.resource;
        },
        async bmVerify() {
          if (!this.addGroupForm.alias) return;
          this.bmVerifyLoding = true;
          const query = {alias: this.addGroupForm.alias};
          if (this.createType === "1") query.id = this.addGroupForm.id;
          const {data} = await Object(c["a"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.isUsed = data.data;
            this.bmVerifyLoding = false;
          }
          this.bmVerifyLoding = false;
        },
        async addGroupSubmit(formRef) {
          this.$refs[formRef].validate(async valid => {
            if (!valid) return false;
            const form = this.addGroupForm;
            if (form.tpl_type === "default") form.order_frm_tpl = "default";
            const isProduct = this.createType == "1";
            form[isProduct ? "zjfm_api_id" : "zjmf_api_id"] = this.resource;
            form.is_upstream = "1";
            this.btnLoading = true;
            const {data} = await (isProduct ? Object(s["p"])(form) : Object(s["B"])(form));
            if (data.status !== 200) return this.$message.error(data.msg);
            this.$message.success(data.msg);
            this.getlist();
            this.btnLoading = false;
            this.addGroupDialogVisible = false;
          });
        },
        addGroupClose: function (t) {
          this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.name = "", this.addGroupForm.alias = "", this.addGroupForm.zjmf_api_id = void 0, this.addGroupForm.zjfm_api_id = void 0, this.$refs[t].resetFields();
        },
        editProfit: function (t) {
          var e = /^([1-9]|[1-9]\d|100)$/;
          if (t.loading = !0, !e.test(t.name)) return this.$message.error(this.$lang.number1_100_tips), t.loading = !1, void (t.name = "");
        },
        submitForm: function () {
          this.$router.push({
            path: this.$route.path
          });
        },
        resetForm: function () {},
        async getlist(expandedGroupId) {
          this.tableList = [];
          this.tableLoading = true;
          const query = {keyword: this.search.keywords};
          if (this.id) query.id = this.id;
          const response = await Object(i["f"])(query);
          this.tableLoading = false;
          if (response.data.status != 200) {
            this.tableLoading = false;
            this.$message.error(response.data.msg);
            return;
          }
          this.prefix = response.data.data.prefix;
          const products = response.data.data.products;
          const shops = [];
          for (const shopName in products) {
            const groups = [];
            for (const name in products[shopName]) groups.push({name, products: products[shopName][name]});
            shops.push({name: shopName, groups});
          }
          shops.forEach(shop => {
            shop.children = shop.groups;
            shop.guid = Object(u["a"])();
            this.expandRows.push(shop.guid);
            shop.groups.forEach(group => {
              group.children = group.products;
              group.guid = Object(u["a"])();
              if (shop.groups.length <= 15 || group.id === expandedGroupId) this.expandRows.push(group.guid);
              group.products.forEach(product => {
                product.guid = Object(u["a"])();
              });
            });
          });
          this.tableList = shops;
        },
        getData: function () {
          this.getlist();
        },
        deleteProduct: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async function () {
            const {data} = await Object(s["m"])(t);
            if (data.status !== 200) {
              e.$message.error(data.msg);
            } else {
              e.$message.success(data.msg);
              e.getData();
            }
          }).catch(function () {});
        }
      }
    },
    d = l,
    p = (r("706a"), r("2877")),
    m = Object(p["a"])(d, n, a, !1, null, "38b9b688", null);
  e["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-38b9b688">
.search_div {
  text-align: right;
}
@media screen and (max-width:768px) {
  .search_div {
    text-align: left;
  }
}
</style>
