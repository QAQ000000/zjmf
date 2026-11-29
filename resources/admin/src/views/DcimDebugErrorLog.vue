<template>
<div>
  <div>
    <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="openDialog">{{ $lang.decryption_info }}</el-button>
    <el-input class="ml-10 mr-10" :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="getData" v-model="search.search"></el-input>
    <el-button size="small" type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData">{{ $lang.search }}</el-button>
  </div>
  <el-table class="mt-20 mb-10" :data="tableData" @sort-change="changeSort">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" align="center" width="80" sortable="custom"></el-table-column>
    <el-table-column prop="create_date" :label="$lang.time" align="center" width="180" sortable="custom"></el-table-column>
    <el-table-column prop="ip" label="IP" align="center" width="120"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe" align="center" min-width="120px"></el-table-column>
    <el-table-column prop="admin" :label="$lang.operator" align="center" width="180"></el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.listpages" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "listpages", $event)' @update:page-size='$set(search, "listpages", $event)'></el-pagination>
  <el-dialog :title="dialog.title" width="600px" :visible="dialog.show" @update:visible='$set(dialog, "show", $event)'>
    <el-form ref="elForm" :model="formData" :rules="formRules" size="medium" label-width="140px">
      <el-form-item :label="$lang.decryption_method" prop="type">
        <el-radio-group v-model="formData.type">
          <el-radio :label="0">{{ $lang.decryption_web_info }}</el-radio>
          <el-radio :label="1">{{ $lang.decryption_all }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item :label="$lang.encrypt_data" prop="data">
        <el-input :style='{   width: "85%" }' type="textarea" :autosize="{   minRows: 4,   maxRows: 12 }" :placeholder="$lang.enter_auth_code" clearable="" v-model="formData.data"></el-input>
      </el-form-item>
      <el-form-item v-if="formData.show">
        <div>
          <div>{{ $lang.address }}: {{ formData.info.url }}</div>
          <div>{{ $lang.user }}: {{ formData.info.username }}</div>
          <div>{{ $lang.password }}: {{ formData.info.password }}</div>
          <template v-if="1 === formData.type">
            <div>IP: {{ formData.info.ip }}&#32;{{ $lang.port }}: {{ formData.info.port }}</div>
            <div>SSH{{ $lang.user }}: {{ formData.info.ssh_user }}</div>
            <div>SSH{{ $lang.password }}: {{ formData.info.ssh_pass }}</div>
            <div v-for="(t, r) in formData.info.accused" :key="r">{{ $lang.computer_room }}: {{ t.name || "" }} IP: {{ t.url || "" }}&#32;{{ $lang.port }}: {{ t.port || "" }}</div>
          </template>
        </div>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="dialog.show = false">{{ $lang.shut_down }}</el-button>
      <el-button type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.decrypt }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 4fa8 in js/dcim~31ecd969.0244794b.js:1:5184
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("96cf"), a("1da1")),
    s = a("abe8"),
    i = a("2370"),
    o = {
      data: function () {
        return {
          pageType: "list",
          listFunction: s["g"],
          btnLoading: !1,
          formData: {
            data: null,
            type: 0,
            info: null,
            show: !1
          },
          formRules: {
            data: {
              required: !0,
              message: this.$lang.please_input_encrypt_data,
              trigger: "blur"
            }
          }
        };
      },
      mixins: [i["a"]],
      watch: {},
      methods: {
        openDialog: function () {
          this.$refs.elForm && this.$refs.elForm.resetFields(), this.dialog.show = !0, this.dialog.title = this.$lang.reset_authorization;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 9;
                      break;
                    }
                    return r = {
                      data: e.formData.data,
                      type: e.formData.type
                    }, e.btnLoading = !0, t.next = 5, Object(s["a"])(r);
                  case 5:
                    n = t.sent, l = n.data, e.btnLoading = !1, 200 === l.status ? (e.formData.show = !0, e.formData.info = l.data, e.getData(), e.$message.success(l.msg)) : e.$message.error(l.msg);
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      }
    },
    c = o,
    u = a("2877"),
    d = Object(u["a"])(c, r, n, !1, null, "577e968e", null);
  t["default"] = d.exports;
}
</script>
