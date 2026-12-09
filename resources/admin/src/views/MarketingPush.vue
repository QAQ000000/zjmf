<template>
<div class="box">
  <h5 class="mt-0">{{ $lang.marketing_push_title }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <el-form ref="form" class="mt-20" :model="form" label-width="120px">
    <el-form-item :label="$lang.marketing_information_master_switch" prop="marketing_emails_opt_in">
      <el-switch active-value="1" inactive-value="0" @change="submitForm" v-model="form.marketing_emails_opt_in"></el-switch>
    </el-form-item>
  </el-form>
  <el-tabs @tab-click="tabChange" v-model="activeName">
    <el-tab-pane :label="$lang.push_by_customer" name="clients"></el-tab-pane>
    <el-tab-pane :label="$lang.push_by_product" name="clients_and_host"></el-tab-pane>
    <el-form ref="customerForm" inline="" label-position="top" :model="customerFormData" :rules="customerFormRules" label-width="auto">
      <div class="wrapper__from" :data-title="$lang.client_select">
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.client" prop="cids">
            <wlTreeSelect ref="userTree" :style='{   width: "200px" }' width="295" :placeholder="$lang.all" trigger="click" :props="defaultProps" :filterable="true" :defaultExpandAll="false" checkbox="" nodeKey="id + 'a'" :data="pageData.clients.groups_user" nowrap="" @change="hindleChanged" v-model="customerFormData.cids"></wlTreeSelect>
          </el-form-item>
          <el-form-item :label="$lang.customer_status" prop="client_status">
            <el-select :style='{   width: "200px" }' size="small" multiple="" clearable="" filterable="" :placeholder="$lang.all" @focus="closeTree" v-model="customerFormData.client_status">
              <el-option v-for="e in pageData.client_status" :key="e.id" :label="e.status" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.sell" prop="sale_ids">
            <el-select :style='{   width: "200px" }' size="small" multiple="" clearable="" filterable="" :placeholder="$lang.all" @focus="closeTree" v-model="customerFormData.sale_ids">
              <el-option v-for="e in pageData.sale" :key="e.id" :label="e.user_nickname" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.language" prop="language">
            <el-select :style='{   width: "200px" }' size="small" multiple="" clearable="" filterable="" :placeholder="$lang.all" @focus="closeTree" v-model="customerFormData.language">
              <el-option v-for="(e, t) in pageData.language" :key='"language" + t' :label="e" :value="t"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.nation" prop="country">
            <el-select :style='{   width: "200px" }' size="small" multiple="" clearable="" filterable="" collapse-tags="" :placeholder="$lang.all" @focus="closeTree" v-model="customerFormData.country">
              <el-option v-for="e in pageData.country" :key="e.id" :label="e.name" :value="e.name"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.register_time" prop="country">&#32;{{ $lang.register_time_in }}&#32;<el-input-number style="width: 50px" size="small" :controls="false" :precision="0" :min="0" @focus="closeTree" v-model="customerFormData.start_time"></el-input-number>&#32;{{ $lang.go }}&#32;<el-input-number style="width: 50px" size="small" :controls="false" :precision="0" :min="0" @focus="closeTree" v-model="customerFormData.end_time"></el-input-number>&#32;{{ $lang.days_the_customer }}&#32;</el-form-item>
          <el-form-item class="fixCheckBox ml-20" label=" " prop="certifi_status">
            <span class="mr-10">{{ $lang.whether_the_real_name }}</span>
            <el-checkbox-group @change="closeTree" v-model="customerFormData.certifi_status">
              <el-checkbox :label="1">{{ $lang.have_real_name }}</el-checkbox>
              <el-checkbox :label="0">{{ $lang.no_real_name }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item class="fixCheckBox ml-20" label=" " prop="is_bind_phone">
            <span class="mr-10">{{ $lang.phone_binding_not }}</span>
            <el-checkbox-group @change="closeTree" v-model="customerFormData.is_bind_phone">
              <el-checkbox :label="1">{{ $lang.is_bind }}</el-checkbox>
              <el-checkbox :label="0">{{ $lang.no_bind }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item class="fixCheckBox ml-20" label=" " prop="is_bind_email">
            <span class="mr-10">{{ $lang.whether_bind_mailbox }}</span>
            <el-checkbox-group @change="closeTree" v-model="customerFormData.is_bind_email">
              <el-checkbox :label="1">{{ $lang.is_bind }}</el-checkbox>
              <el-checkbox :label="0">{{ $lang.no_bind }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
        </el-row>
      </div>
      <div v-show="activeName==='clients_and_host'">
        <div class="wrapper__from mt-20" :data-title="$lang.select_commodity">
          <el-row class="max-1200 ml-23">
            <el-form-item :label="$lang.commodity_name" prop="pids">
              <wlTreeSelect ref="productTree" :style='{   width: "200px" }' width="295" :placeholder="$lang.all" :props="defaultPropsPro" :filterable="true" :defaultExpandAll="false" checkbox="" nodeKey="id + 'b'" :data="pageData.products" nowrap="" @change="hindleChangedPro" v-model="customerFormData.pids"></wlTreeSelect>
            </el-form-item>
            <el-form-item :label="$lang.host_state" prop="domainstatus">
              <el-select :style='{   width: "200px" }' size="small" multiple="" clearable="" filterable="" :placeholder="$lang.all" @focus="closeTree" v-model="customerFormData.domainstatus">
                <el-option v-for="e in pageData.domainstatus" :key="e.id" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.commodity_port" prop="interface_ids">
              <wlTreeSelect ref="faceTree" :style='{   width: "200px" }' width="295" :placeholder="$lang.all" :props="defaultPropsFace" :filterable="true" :defaultExpandAll="false" checkbox="" nodeKey="id + 'c'" :data="pageData.api_type" nowrap="" @change="hindleChangedFace" v-model="customerFormData.api_type"></wlTreeSelect>
            </el-form-item>
          </el-row>
        </div>
      </div>
    </el-form>
  </el-tabs>
  <el-row class="tac mt-20">
    <el-button size="small" type="primary" @click="writeMessage">{{ $lang.write_the_message }}</el-button>
  </el-row>
</div>
</template>

<script>
// Baseline module 3f33 in js/MarketingPush~31ecd969.be36c10b.js:1:1037
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4de4"), a("4160"), a("caad"), a("c975"), a("d3b7"), a("ac1f"), a("25f0"), a("2532"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    o = a("0fe6"),
    l = a("ce3c"),
    i = a("7ded"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.marketing_push
      },
      data: function () {
        return {
          form: {
            marketing_emails_opt_in: "0"
          },
          mineStatus: "",
          treedata: [],
          defaultProps: {
            children: "client",
            label: "name"
          },
          defaultPropsPro: {
            children: "product",
            label: "name"
          },
          defaultPropsFace: {
            children: "child",
            label: "name"
          },
          activeName: "clients",
          pageData: {
            clients: {
              groups_user: []
            },
            api_type: []
          },
          customerFormData: {
            send_type: "clients",
            client_ids: [],
            client_status: [],
            sale_ids: [],
            country: [],
            language: [],
            reg_times: [],
            certifi_status: [0, 1],
            is_bind_phone: [0, 1],
            is_bind_email: [0, 1],
            product_ids: [],
            interface_ids: [],
            domainstatus: [],
            pids: [],
            cids: [],
            start_time: void 0,
            end_time: void 0,
            api_type: []
          },
          customerFormRules: {},
          proFormRules: {},
          professionalFunc: ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"]
        };
      },
      methods: {
        submitForm: function () {
          var e = this;
          Object(l["f"])(this.form).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : (e.$message({
              message: t.data.msg,
              type: "success"
            }), e.getConfigData());
          });
        },
        getConfigData: function () {
          var e = this,
            t = ["marketing_emails_opt_in"];
          Object(l["a"])({
            param: t
          }).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : e.form = t.data.data;
          });
        },
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/399.html");
        },
        closeTree: function () {
          this.$refs.userTree.closeOptions(), this.$refs.faceTree.closeOptions(), this.$refs.productTree.closeOptions();
        },
        hindleChanged: function (e) {
          var t = this,
            a = e.filter(function (e) {
              return !e.flag;
            });
          this.customerFormData.client_ids = [], a.forEach(function (e) {
            t.customerFormData.client_ids.push(e.id);
          });
        },
        hindleChangedPro: function (e) {
          var t = this,
            a = e.filter(function (e) {
              return !e.flag;
            });
          this.customerFormData.product_ids = [], a.forEach(function (e) {
            t.customerFormData.product_ids.push(e.id);
          });
        },
        hindleChangedFace: function (e) {
          var t = this,
            a = e.filter(function (e) {
              return !e.flag;
            });
          this.customerFormData.interface_ids = [], a.forEach(function (e) {
            t.customerFormData.interface_ids.push(e.id);
          });
        },
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r, s, n, l, i, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["f"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 !== r.status) e.$message.error(r.msg);else {
                    for (n in e.pageData = r.data, e.pageData.clients.groups_user = r.data.clients.groups_user.filter(function (t) {
                      return t.flag = "group", !e.$valIsNull(t.client);
                    }), e.pageData.products = r.data.products.filter(function (t) {
                      return t.flag = "group", !e.$valIsNull(t.product);
                    }), e.pageData.api_type = r.data.api_type.filter(function (t) {
                      return t.flag = "group", !e.$valIsNull(t.child);
                    }), s = [], r.data.domainstatus) l = r.data.domainstatus[n], i = {
                      label: l,
                      value: n
                    }, (s || []).push(i);
                    e.pageData.domainstatus = s, c = [], r.data.client_status.forEach(function (e) {
                      c.push(e.id);
                    }), e.customerFormData.client_status = c;
                  }
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        tabChange: function () {
          this.customerFormData.send_type = this.activeName;
        },
        writeMessage: function () {
          if (this.professionalFunc.includes("marketingPush")) {
            for (var e = [], t = 0; t < this.customerFormData.client_ids.length; t++) {
              var a = this.customerFormData.client_ids[t];
              -1 !== a.toString().indexOf("_") ? e.push(a.split("_")[1]) : e.push(a);
            }
            this.customerFormData.client_ids = e, this.customerFormData.reg_times = [this.customerFormData.start_time, this.customerFormData.end_time], localStorage.setItem("yxquery", JSON.stringify(this.customerFormData)), this.$router.push({
              path: "message-write"
            });
          } else this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        },
        getCommon: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["b"])();
                case 2:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : void 0;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        this.getConfigData(), this.getData(), this.getCommon();
      },
      mounted: function () {}
    },
    u = c,
    m = (a("bec8"), a("2877")),
    d = Object(m["a"])(u, r, s, !1, null, "6cb2413e", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-6cb2413e">
.box {
  font-size: 12px;
}
.box::v-deep .selected-box {
  padding-left: 15px;
}
.box .title {
  font-size: 16px;
  color: #333;
  font-weight: 700;
}
.box::v-deep .el-icon-close {
  display: none;
}
.box::v-deep .wl-treeselect-popover {
  max-width: 380px !important;
}
.box .customer-box,.box .product-box {
  border: 1px solid #eee;
  border-radius: 3px;
  padding-top: 10px;
}
</style>
