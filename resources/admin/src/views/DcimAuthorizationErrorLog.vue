<template>
<div>
  <el-input class="mr-10" :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="getData" v-model="search.search"></el-input>
  <el-button size="small" type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData">{{ $lang.search }}</el-button>
  <el-table class="mt-20 mb-10" :data="tableData" @sort-change="changeSort">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="date" :label="$lang.time" align="center" width="180" sortable="custom"></el-table-column>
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
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.listpages" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "listpages", $event)' @update:page-size='$set(search, "listpages", $event)'></el-pagination>
  <el-dialog :title="dialog.title" width="600px" :visible="dialog.show" @update:visible='$set(dialog, "show", $event)'>
    <el-form ref="elForm" :model="formData" :rules="formRules" size="medium" label-width="140px">
      <el-form-item :label="$lang.auth_code" prop="license">
        <el-input :style='{   width: "85%" }' :placeholder="$lang.enter_auth_code" clearable="" v-model="formData.license"></el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="dialog.show = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 40d3 in js/dcim~31ecd969.0244794b.js:1:1364
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("99af"), a("4160"), a("159b"), a("abe8")),
    s = a("2370"),
    i = {
      data: function () {
        return {
          pageType: "list",
          listFunction: l["e"],
          formData: {
            license: null
          },
          formRules: {
            license: {
              required: !0,
              message: this.$lang.enter_auth_code,
              trigger: "blur"
            }
          }
        };
      },
      mixins: [s["a"]],
      watch: {},
      methods: {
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
    c = a("2877"),
    u = Object(c["a"])(o, r, n, !1, null, "55c5649d", null);
  t["default"] = u.exports;
}
</script>
