<template>
<div class="contract-set">
  <h2>{{ $lang.contract_setup }}</h2>
  <el-tabs @tab-click="freeChange" v-model="activeName">
    <el-tab-pane :label="$lang.system_setting" name="first">
      <SystemSet v-if='"first" == activeName'></SystemSet>
    </el-tab-pane>
    <el-tab-pane :label="$lang.contract_template_management" name="second">
      <TemplateManage v-if='"second" == activeName'></TemplateManage>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div>
  <el-row>
    <el-form ref="elFormEdit" size="small" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-form-item :label="$lang.enable_promotion_or_not" prop="affiliate_enabled">
        <span slot="label">&#32;{{ $lang.contract_function }}&#32;<el-popover placement="bottom-start" trigger="hover"><el-row><el-col :span="24">{{ $lang.open_contract_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-switch active-value="1" inactive-value="0" @change="freeChange" v-model="formData.contract_open"></el-switch>
      </el-form-item>
      <template v-if='"1" == formData.contract_open'>
        <el-form-item :label="$lang.name_our_company" prop="contract_institutions">
          <el-input :placeholder="$lang.enter_company_name" v-model="formData.contract_institutions"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.the_unit_address" prop="contract_address">
          <el-input :placeholder="$lang.enter_unit_adress" v-model="formData.contract_address"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.the_contact" prop="contract_username">
          <el-input :placeholder="$lang.enter_the_contact" v-model="formData.contract_username"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.phone_number" prop="contract_phonenumber">
          <el-input :placeholder="$lang.enter_phone_number_two" v-model.trim="formData.contract_phonenumber"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.Eemail">
          <el-input :placeholder="$lang.enter_eemail" v-model="formData.contract_email"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.receiving_address" prop="contract_consignee_address">
          <el-input :placeholder="$lang.enter_receiving_address" v-model="formData.contract_consignee_address"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.postal_code">
          <el-input-number :controls="false" :placeholder="$lang.enter_postal_code" v-model="formData.contract_postcode"></el-input-number>
        </el-form-item>
        <el-form-item :label="$lang.contract_postage" prop="contract_postcode_fee">
          <el-input :placeholder="$lang.please_enter_the_fee" v-model="formData.contract_postcode_fee">
            <span slot="append">{{ currency.suffix }}</span>
          </el-input>
        </el-form-item>
        <el-form-item :label="$lang.rules_generating_contract_number" prop="contract_number_custom">
          <el-radio-group v-model="formData.contract_number_custom">
            <el-radio label="0">{{ $lang.the_default }}</el-radio>
            <el-radio label="1">{{ $lang.custom }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if='"1" == formData.contract_number_custom' :label="$lang.custom_prefix" prop="contract_number_prefix">
          <el-input :placeholder="$lang.enter_custom_prefix" v-model="formData.contract_number_prefix"></el-input>
        </el-form-item>
        <el-form-item v-if='"1" == formData.contract_number_custom' :label="$lang.length_contract_number" prop="contract_number">
          <el-input :placeholder="$lang.enter_length_contract_number" v-model="formData.contract_number">
            <span slot="append">{{ $lang.position }}</span>
          </el-input>
        </el-form-item>
        <el-form-item :label="$lang.contract_cover">
          <el-upload ref="pdfLogo" class="upload-demo" :action="attachmentAction" list-type="picture" :on-success="attachmentSuccessUpload" :file-list="fileList" :on-remove="onRemove" :data="fileData" with-credentials="" name="image" accept=".png,.jpg,.gif">
            <el-button size="small" type="primary">{{ $lang.upload_pictures }}</el-button>
            <span style="margin-left: 10px; color: #999">{{ $lang.resolution_recommendations }}</span>
          </el-upload>
        </el-form-item>
        <el-form-item :label="$lang.company_seal" prop="contract_company_logo">
          <el-upload ref="companyLogo" class="upload-demo" :action="attachmentAction" list-type="picture" :on-success="attachmentSuccessUploadTwo" :file-list="fileListTwo" :on-remove="onRemoveTwo" :data="fileData" with-credentials="" name="image" accept=".png,.jpg,.gif">
            <el-button size="small" type="primary">{{ $lang.upload_pictures }}</el-button>
            <span style="margin-left: 10px; color: #999">{{ $lang.resolution_recommendations }}</span>
          </el-upload>
        </el-form-item>
      </template>
    </el-form>
  </el-row>
  <div>
    <el-button type="primary" :loading="btnLoading" size="small" @click="submit">{{ $lang.save }}</el-button>
    <el-button size="small" @click="getDetail">{{ $lang.cancel }}</el-button>
  </div>
</div>
</legacy-template>

<legacy-template index="2">
<div class="templateManage">
  <div class="info-add">
    <el-button icon="el-icon-plus" size="small" type="primary" @click='$router.push("add_contract")'>{{ $lang.add_contract }}</el-button>
    <div class="info-search">
      <div class="status-search mr-10">
        <span>{{ $lang.state_screen }}:</span>
        <el-select :placeholder="$lang.please_choose" size="small" v-model="formData.status">
          <el-option :label="$lang.all" :value="void 0"></el-option>
          <el-option :label="$lang.start_using" value="1"></el-option>
          <el-option :label="$lang.disable" value="0"></el-option>
        </el-select>
      </div>
      <div class="mr-10">
        <el-input size="small" @keyup.enter.native="getData()" v-model="formData.keyword"></el-input>
      </div>
      <div>
        <el-button icon="el-icon-search" size="small" type="primary" :loading="tableLoading" @click="getData()">{{ $lang.search }}</el-button>
      </div>
    </div>
  </div>
  <el-table v-loading="tableLoading" style="width: 100%" border="" :data="tableData">
    <el-table-column type="selection" width="55" align="center"></el-table-column>
    <el-table-column label="ID" prop="id" align="center">
      <template slot-scope="{ row: r }">
        <el-link type="primary" @click="handleEditContract(r.id)">{{ r.id }}</el-link>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.contract_name" prop="name" align="center"></el-table-column>
    <el-table-column :label="$lang.state" align="center">
      <template slot-scope="{ row: r }">
        <el-tag v-if="1 == r.status" type="success" effect="dark" size="small">{{ $lang.start_using }}</el-tag>
        <el-tag v-if="0 == r.status" type="danger" effect="dark" size="small">{{ $lang.disable }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.forced_sign" align="center">
      <template slot-scope="{ row: r }">
        <span v-if="1 == r.force">{{ $lang.yes }}</span>
        <span v-if="0 == r.force">{{ $lang.fou }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.signed_to_be" align="center">
      <template slot-scope="{ row: r }"><span>{{ r.signed }}</span>/<span>{{ r.sign }}</span></template>
    </el-table-column>
    <el-table-column :label="$lang.contains_product">
      <template slot-scope="{ row: r }">
        <p class="content" v-html="r.product_name"></p>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.remark" prop="remark"></el-table-column>
    <el-table-column :label="$lang.operation">
      <template slot-scope="{ row: r }">
        <el-link type="primary" @click="handleEditContract(r.id)">{{ $lang.modification }}</el-link>
        <el-link type="danger" @click="handleDeleteContract(r.id)">{{ $lang.delete }}</el-link>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination layout="total, sizes, prev, pager, next, jumper" :disabled="tableLoading" :page-sizes="[10, 15, 20, 25, 50, 100]" :current-page="formData.page" :page-size="formData.limit" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</legacy-template>

<script>
// Baseline module 4e28 in js/taskQueue~31ecd969.cd10ea73.js:1:15750
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("b0c0"), __adminRender1),
    s = __adminStaticRenderFns1,
    c = (a("ac1f"), a("1276"), a("5530")),
    i = (a("96cf"), a("1da1")),
    l = a("ce3c"),
    u = {
      name: "systemSet",
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          val: !0,
          value: "",
          currency: {},
          fileData: {
            type: "contract"
          },
          attachmentAction: this.$baseUrl + "/upload_image",
          formData: {
            contract_open: "0",
            contract_limit_custom: "0",
            contract_limit: "",
            contract_institutions: "",
            contract_phonenumber: "",
            contract_consignee_address: "",
            contract_postcode: "",
            contract_postcode_fee: "",
            contract_number_custom: "0",
            contract_number_prefix: "",
            contract_number: "",
            contract_pdf_logo: void 0,
            contract_company_logo: void 0,
            contract_address: "",
            contract_username: "",
            contract_email: ""
          },
          contract_pdf_logo: "",
          contract_company_logo: "",
          rules: {
            contract_limit: [{
              required: !0,
              message: this.$lang.enter_application_time_limit,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.enter_number,
              trigger: "blur"
            }],
            contract_institutions: [{
              required: !0,
              message: this.$lang.enter_company_name,
              trigger: "blur"
            }],
            contract_phonenumber: [{
              required: !0,
              message: this.$lang.enter_phone_number_two,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^([\d-+]{0,20})$/,
              message: this.$lang.enter_number,
              trigger: "blur"
            }],
            contract_consignee_address: [{
              required: !0,
              message: this.$lang.enter_receiving_address,
              trigger: "blur"
            }],
            contract_postcode_fee: [{
              required: !0,
              message: this.$lang.please_enter_the_fee,
              trigger: "blur"
            }, {
              required: !0,
              message: this.$lang.enter_number,
              pattern: /^(0|[1-9]\d{0,9})$/,
              trigger: "blur"
            }],
            contract_number_prefix: [{
              required: !0,
              message: this.$lang.enter_custom_prefix,
              trigger: "blur"
            }],
            contract_number: [{
              required: !0,
              message: this.$lang.enter_length_contract_number,
              trigger: "blur"
            }, {
              required: !0,
              message: this.$lang.enter_number,
              pattern: /^(0|[1-9]\d{0,9})$/,
              trigger: "blur"
            }],
            contract_address: [{
              required: !0,
              message: this.$lang.enter_unit_adress,
              trigger: "blur"
            }],
            contract_username: [{
              required: !0,
              message: this.$lang.enter_the_contact,
              trigger: "blur"
            }],
            contract_company_logo: [{
              required: !0,
              message: this.$lang.upload_company_seal,
              trigger: "blur"
            }],
            contract_number_custom: [{
              required: !0,
              message: this.$lang.upload_company_seal,
              trigger: "blur"
            }]
          },
          btnLoading: !1,
          fileList: [],
          fileListTwo: []
        };
      },
      mounted: function () {
        0 != sessionStorage.getItem("zjmf_cw_license_type") ? this.getDetail() : this.formData.contract_open = "0";
      },
      methods: {
        freeChange: function (t) {
          1 == t && 0 == sessionStorage.getItem("zjmf_cw_license_type") && (this.formData.contract_open = "0", this.$message.warning(this.$lang.free_version_this_feature_is_not_available));
        },
        getDetail: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["e"])();
                case 2:
                  if (a = e.sent, 200 == a.data.status) {
                    e.next = 5;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(a.data.msg));
                case 5:
                  for (r in t.currency = a.data.data.currency, a.data.data) t.formData[r] = a.data.data[r];
                  n = a.data.data.contract_pdf_logo.split("/"), o = a.data.data.contract_company_logo.split("/"), t.$valIsNull(a.data.data.contract_pdf_logo) || (t.fileList = [{
                    name: n[n.length - 1],
                    url: a.data.data.contract_pdf_logo
                  }]), t.$valIsNull(a.data.data.contract_company_logo) || (t.fileListTwo = [{
                    name: o[o.length - 1],
                    url: a.data.data.contract_company_logo
                  }]), t.contract_pdf_logo = a.data.data.contract_pdf_logo, t.contract_company_logo = a.data.data.contract_company_logo;
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submit: function () {
          var t = this;
          this.$refs.elFormEdit.validate(function () {
            var e = Object(i["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 12;
                      break;
                    }
                    return r = Object(c["a"])({}, t.formData), t.formData.contract_company_logo == t.contract_company_logo && (r.contract_company_logo = void 0), t.formData.contract_pdf_logo == t.contract_pdf_logo && (r.contract_pdf_logo = void 0), t.btnLoading = !0, e.next = 7, Object(l["i"])(r);
                  case 7:
                    if (n = e.sent, t.btnLoading = !1, 200 == n.data.status) {
                      e.next = 11;
                      break;
                    }
                    return e.abrupt("return", t.$message.error(n.data.msg));
                  case 11:
                    t.$message({
                      message: t.$lang.save_successfully,
                      type: "success"
                    });
                  case 12:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        attachmentSuccessUpload: function (t, e, a) {
          200 == t.status ? (this.formData.contract_pdf_logo = t.savename, this.fileList = [{
            name: t.savename,
            url: t.tmp
          }], this.$refs.pdfLogo.uploadFiles.length > 1 && this.$refs.pdfLogo.uploadFiles.shift()) : (e.status = "error", this.$message.error(t.msg));
        },
        onRemove: function () {
          this.fileList = [], this.formData.contract_pdf_logo = "";
        },
        attachmentSuccessUploadTwo: function (t, e, a) {
          200 == t.status ? (this.formData.contract_company_logo = t.savename, this.fileListTwo = [{
            name: t.savename,
            url: t.tmp
          }], this.$refs.companyLogo.uploadFiles.length > 1 && this.$refs.companyLogo.uploadFiles.shift()) : (e.status = "error", this.$message.error(t.msg));
        },
        onRemoveTwo: function () {
          this.fileListTwo = [], this.formData.contract_company_logo = "";
        }
      }
    },
    d = u,
    m = (a("fb46"), a("2877")),
    p = Object(m["a"])(d, o, s, !1, null, "46ebfe5e", null),
    f = p.exports,
    _ = __adminRender2,
    g = __adminStaticRenderFns2,
    b = (a("a9e3"), a("f32a")),
    h = {
      name: "templateManage",
      data: function () {
        return {
          tableLoading: !1,
          formData: {
            keyword: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            status: void 0
          },
          total: void 0,
          tableData: []
        };
      },
      created: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (t) for (var e in JSON.parse(t)) this.formData[e] = JSON.parse(t)[e];
        this.getData();
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.$urlUpdate(t.formData, location.href, t.$route.query), t.tableLoading = !0, e.next = 4, Object(b["d"])(t.formData);
                case 4:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 8;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(r.msg));
                case 8:
                  t.tableData = r.data.contracts, t.total = r.data.total, t.tableLoading = !1;
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (t) {
          this.formData.page = t, this.getData();
        },
        handleSizeChange: function (t) {
          this.formData.limit = t, this.getData();
        },
        handleDeleteContract: function (t) {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, e.$confirm(e.$lang.operation_will_permanent_delete_contract, e.$lang.hint, {
                    cancelButtonText: e.$lang.cancel,
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonClass: "btn-custom-cancel",
                    type: "warning"
                  }).catch(function (t) {
                    return t;
                  });
                case 2:
                  if (r = a.sent, "confirm" != r) {
                    a.next = 14;
                    break;
                  }
                  return a.next = 6, Object(b["b"])(t);
                case 6:
                  if (n = a.sent, o = n.data, 200 === o.status) {
                    a.next = 10;
                    break;
                  }
                  return a.abrupt("return", e.$message.error(o.msg));
                case 10:
                  e.$message({
                    message: e.$lang.successfully_delete,
                    type: "success"
                  }), e.getData(), a.next = 15;
                  break;
                case 14:
                  e.$message(e.$lang.operation_cancelled);
                case 15:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleEditContract: function (t) {
          this.$router.push({
            name: "addContract",
            query: {
              id: t
            }
          });
        }
      }
    },
    v = h,
    $ = (a("4a45"), Object(m["a"])(v, _, g, !1, null, "743e0614", null)),
    y = $.exports,
    D = {
      metaInfo: {
        title: window.zjmf_cw_lang.contract_setup
      },
      components: {
        SystemSet: f,
        TemplateManage: y
      },
      name: "contractSet",
      data: function () {
        return {
          activeName: this.$route.query.active ? this.$route.query.active : "first"
        };
      },
      methods: {
        freeChange: function (t) {
          if ("second" == t.name && 0 == sessionStorage.getItem("zjmf_cw_license_type")) return this.activeName = "first", void this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        }
      }
    },
    k = D,
    x = Object(m["a"])(k, r, n, !1, null, "47d9f2ef", null);
  e["default"] = x.exports;
}
</script>
