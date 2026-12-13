<template>
<div>
  <h2>{{ $lang.authorization_details }}</h2>
  <el-form ref="elForm" :model="formData" :rules="rules" size="small" label-width="auto" label-position="top">
    <el-form-item :label="$lang.auth_code" prop="license">
      <span>{{ formData.license }}</span>
    </el-form-item>
    <el-form-item :label="$lang.client" prop="name">
      <el-input :style='{   width: "260px" }' :placeholder="$lang.please_enter_client" clearable="" v-model="formData.name"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.versions" prop="version">
      <el-input :style='{   width: "260px" }' :placeholder="$lang.please_enter_versions" clearable="" v-model="formData.version"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.authorized_ip" prop="ip">
      <el-input :style='{   width: "260px" }' :placeholder="$lang.authorized_ip_pla" clearable="" v-model="formData.ip"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.price" prop="price">
      <el-input-number :controls="false" :placeholder="$lang.price" :step="1" :precision="2" v-model="formData.price"></el-input-number>
    </el-form-item>
    <el-form-item :label="$lang.authorized_type" prop="authorize_type">
      <el-radio-group size="medium" v-model="formData.authorize_type">
        <el-radio v-for="(t, r) in authorize_typeOptions" :key="r" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item :label="$lang.bushu_type" prop="network_type">
      <el-radio-group size="medium" v-model="formData.network_type">
        <el-radio v-for="(t, r) in network_typeOptions" :key="r" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item :label="$lang.authorized_num" prop="diver_sum">
      <el-input-number :controls="false" :placeholder="$lang.authorized_num_pla" :step="1" step-strictly="" :min="1" v-model="formData.diver_sum"></el-input-number>
    </el-form-item>
    <el-form-item :label="$lang.beikong_type" prop="max_accused">
      <el-input-number :controls="false" :placeholder="$lang.beikong_type_pla" :step="1" step-strictly="" :min="1" v-model="formData.max_accused"></el-input-number>
    </el-form-item>
    <el-form-item :label="$lang.ljs_lmc_num" prop="lmc_num">
      <el-input-number :controls="false" :placeholder="$lang.ljs_lmc_num" :step="1" step-strictly="" :min="1" v-model="formData.lmc_num"></el-input-number>
    </el-form-item>
    <el-form-item :label="$lang.ljs_lc_num" prop="lc_num">
      <el-input-number :controls="false" :placeholder="$lang.ljs_lc_num" :step="1" step-strictly="" :min="1" v-model="formData.lc_num"></el-input-number>
    </el-form-item>
    <el-form-item :label="$lang.beikong_type" prop="accused_num">
      <span>{{ formData.accused_num }}</span>
    </el-form-item>
    <el-form-item :label="$lang.number_of_servers" prop="hardware">
      <span>{{ formData.hardware }}</span>
    </el-form-item>
    <el-form-item :label="$lang.jiaohuanji_num" prop="switch">
      <span>{{ formData.switch }}</span>
    </el-form-item>
    <el-form-item :label="$lang.pdu_sb_num" prop="hardware_pdu">
      <span>{{ formData.hardware_pdu }}</span>
    </el-form-item>
    <el-form-item :label="$lang.create_time" prop="create_date">
      <el-date-picker :style='{   width: "260px" }' format="yyyy-MM-dd" value-format="yyyy-MM-dd" :placeholder="$lang.create_time_pla" clearable="" v-model="formData.create_date"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.expire_date" prop="next_date">
      <el-date-picker :style='{   width: "260px" }' format="yyyy-MM-dd" value-format="yyyy-MM-dd" :placeholder="$lang.next_date_pla" clearable="" v-model="formData.next_date"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.additional_products" prop="addition">
      <el-checkbox-group :style='{   maxWidth: "800px" }' v-model="formData.addition">
        <el-checkbox v-for="(t, r) in addition" :key="r" :label="r">{{ t }}</el-checkbox>
      </el-checkbox-group>
    </el-form-item>
    <el-form-item :label="$lang.teshu_products" prop="addons">
      <el-checkbox-group :style='{   maxWidth: "800px" }' v-model="formData.addons">
        <el-checkbox v-for="(t, r) in addons" :key="r" :label="r">{{ t }}</el-checkbox>
      </el-checkbox-group>
    </el-form-item>
    <el-form-item :label="$lang.extended_functions" prop="expansion">
      <el-checkbox-group :style='{   maxWidth: "800px" }' v-model="formData.expansion">
        <el-checkbox v-for="(t, r) in expansion" :key="r" :label="r">{{ t }}</el-checkbox>
      </el-checkbox-group>
    </el-form-item>
    <el-form-item :label="$lang.remark" prop="remarks">
      <el-input :style='{   width: "260px" }' type="textarea" :placeholder="$lang.enter_remarks" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="formData.remarks"></el-input>
    </el-form-item>
    <el-form-item size="large">
      <el-button type="primary" @click="submitForm">{{ $lang.submit }}</el-button>
      <el-button @click="resetForm">{{ $lang.reset }}</el-button>
      <el-button type="success" @click='push("pushHotRes")'>{{ $lang.push_update_hot }}</el-button>
      <el-button type="success" @click='push("pushHotCommonRes")'>{{ $lang.push_update_normal }}</el-button>
    </el-form-item>
  </el-form>
  <template v-if="tableData1.length &gt; 0">
    <h4>{{ $lang.authorization_log }}</h4>
    <el-table class="mt-20 mb-10" :data="tableData1">
      <el-table-column prop="date" :label="$lang.time" align="center" width="180"></el-table-column>
      <el-table-column prop="ip" label="IP" align="center" width="120"></el-table-column>
      <el-table-column prop="detail" :label="$lang.authorization_information" align="center" min-width="220px" :formatter="detail"></el-table-column>
      <el-table-column prop="status" :label="$lang.state" align="center" width="90">
        <template slot-scope="{ row: r }">
          <el-tag v-if='"0" === r.status' size="small" type="danger">{{ $lang.fail }}</el-tag>
          <el-tag v-else-if='"1" === r.status' size="small" type="success">{{ $lang.succeed }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="remarks" :label="$lang.fail_reason" align="center" width="120px"></el-table-column>
    </el-table>
    <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.listpages" layout="total, sizes, prev, pager, next, jumper" :total="search.total1" @size-change="getData" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "listpages", $event)' @update:page-size='$set(search, "listpages", $event)'></el-pagination>
  </template>
  <template v-if="tableData2.length &gt; 0">
    <h4>{{ $lang.operation_log }}</h4>
    <el-table class="mt-20 mb-10" :data="tableData2">
      <el-table-column prop="date" :label="$lang.time" align="center" width="180"></el-table-column>
      <el-table-column prop="ip" label="IP" align="center" width="120"></el-table-column>
      <el-table-column prop="description" :label="$lang.opertion_detail" align="center" min-width="220px"></el-table-column>
    </el-table>
    <el-pagination :current-page="search.page2" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.listpages2" layout="total, sizes, prev, pager, next, jumper" :total="search.total2" @size-change="getData" @current-change="getData" @update:currentPage='$set(search, "page2", $event)' @update:current-page='$set(search, "page2", $event)' @update:pageSize='$set(search, "listpages2", $event)' @update:page-size='$set(search, "listpages2", $event)'></el-pagination>
  </template>
</div>
</template>

<script>
// Baseline module 6aae in js/dcim~31ecd969.0244794b.js:1:18127
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("99af"), a("4160"), a("a9e3"), a("b64b"), a("ac1f"), a("841c"), a("159b")),
    s = a("abe8"),
    i = {
      components: {},
      props: [],
      data: function () {
        return {
          formData: {
            license: null,
            name: void 0,
            version: void 0,
            price: void 0,
            field116: "1",
            network_type: "0",
            ip: void 0,
            diver_sum: void 0,
            max_accused: void 0,
            lmc_num: void 0,
            lc_num: void 0,
            create_date: null,
            next_date: null,
            addition: [],
            addons: [],
            expansion: [],
            remarks: void 0
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_client,
              trigger: "blur"
            }],
            version: [{
              required: !0,
              message: this.$lang.please_enter_versions,
              trigger: "blur"
            }],
            price: [{
              required: !0,
              message: this.$lang.price,
              trigger: "blur"
            }],
            field116: [{
              required: !0,
              message: this.$lang.authorization_type_none_tips,
              trigger: "change"
            }],
            network_type: [{
              required: !0,
              message: this.$lang.bushu_type_none_tips,
              trigger: "change"
            }],
            ip: [{
              pattern: /^((25[0-5]|2[0-4]\d|[01]?\d\d?)($|(?!\.$)\.)){4}$/,
              message: this.$lang.ip_error_tips,
              trigger: "blur"
            }],
            diver_sum: [],
            max_accused: [],
            lmc_num: [],
            lc_num: [],
            create_date: [],
            next_date: [],
            remarks: []
          },
          authorize_typeOptions: [{
            label: this.$lang.specialty_version,
            value: "0"
          }, {
            label: this.$lang.phb,
            value: "1"
          }],
          network_typeOptions: [{
            label: this.$lang.wwbs,
            value: "0"
          }, {
            label: this.$lang.nwbs,
            value: "1"
          }],
          search: {
            id: this.$route.query.id,
            page: 1,
            total1: 0,
            listpages: Number(localStorage.getItem("limit")) || 50,
            page2: 1,
            total2: 0,
            listpages2: Number(localStorage.getItem("limit")) || 50
          },
          tableData1: [],
          tableData2: [],
          addition: [],
          addons: [],
          expansion: []
        };
      },
      computed: {},
      watch: {},
      created: function () {
        this.getData();
      },
      methods: {
        getData: async function () {
          var a = await Object(s["c"])(this.search), r = a.data;
          r.data && (this.addition = r.data.addition, this.addons = r.data.addons, this.expansion = r.data.expansion, this.formData = r.data.detail, this.tableData1 = r.data.log.list, this.search.total1 = parseInt(r.data.log.sum), this.tableData2 = r.data.log2.list, this.search.total2 = parseInt(r.data.log2.sum), this.formData.addition = Object.keys(this.formData.addition), this.formData.addons = Object.keys(this.formData.addons), this.formData.expansion = Object.keys(this.formData.expansion));
        },
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return !1;
            var r = await Object(s["k"])(this.formData), n = r.data;
            200 === n.status ? (this.$message.success(n.msg), this.getData()) : this.$message.error(n.msg);
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields(), this.getData();
        },
        push: async function (e) {
          var r = "pushHotRes" === e ? s["i"] : s["h"], n = await r({
            id: this.search.id
          }), l = n.data;
          200 === l.status ? this.$message.success(l.msg) : this.$message.error(l.msg);
        },
        detail: function (e) {
          if (e.detail) {
            var t = e.detail,
              a = "";
            return (t.accused_ip || []).forEach(function (e, r) {
              a += e + (r !== t.accused_ip.length - 1 ? "," : "");
            }), "允许授权数量:".concat(t.diver_sum || "", "(").concat(t.accused_num || "", "), 已授权数量:").concat(t.diver_count || "", "\n          (").concat(t.hardware || "", "+").concat(t.switch || "", "+").concat(t.hardware_pdu || "", "),被控IP地址:(").concat(a, ")");
          }
          return "-";
        }
      }
    },
    o = i,
    c = (a("70f9"), a("2877")),
    u = Object(c["a"])(o, r, n, !1, null, null, null);
  t["default"] = u.exports;
}
</script>
