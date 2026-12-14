<template>
<div class="friendly_link">
  <h2>{{ $lang.friendly_link }}</h2>
  <el-row class="btn-box" :gutter="10">
    <el-col :xl="2" :lg="3" :md="3" :sm="4" :xs="24">
      <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="dialogVisible = true">{{ $lang.add_link }}</el-button>
    </el-col>
    <el-col :xl="4" :lg="6" :md="6" :sm="8" :xs="12">
      <el-input size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="getData" v-model="formData.keywords"></el-input>
    </el-col>
    <el-col :xl="1" :lg="2" :md="2" :sm="2" :xs="1">
      <el-button size="small" type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData">{{ $lang.search }}</el-button>
    </el-col>
  </el-row>
  <el-table v-loading="tableLoading" :data="tableData">
    <el-table-column label="ID" prop="id" align="center"></el-table-column>
    <el-table-column :label="$lang.name_designation" prop="name" align="center"></el-table-column>
    <el-table-column :label="$lang.address" prop="domain" align="center"></el-table-column>
    <el-table-column :label="$lang.tag" prop="link_tag" align="center"></el-table-column>
    <el-table-column :label="$lang.state" align="center">
      <template slot-scope="{ row: a }">
        <span v-if="1 === a.is_open">
          <i class="el-icon-circle-check yes-icon"></i>
        </span>
        <span v-if="0 === a.is_open">
          <i class="el-icon-circle-close no-icon"></i>
        </span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation">
      <template slot-scope="{ row: a }">
        <el-link type="primary" @click="handleIsEditLink(a)">{{ $lang.edit }}</el-link>
        <el-link type="danger" @click="handleDeleteLink(a.id)">{{ $lang.delete }}</el-link>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="formData.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="formData.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" :disabled="tableLoading" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog :title="linkForm.id ? $lang.edit_link : $lang.add_link" :visible="dialogVisible" width="30%" @update:visible="dialogVisible = $event" @closed='handleLinkClosed("linkRef")'>
    <el-form ref="linkRef" label-position="right" label-width="50px" size="small" :model="linkForm" :rules="linkRules">
      <el-form-item :label='$lang.name_designation + ":"' prop="name">
        <el-input :placeholder="$lang.please_enter_name" v-model="linkForm.name"></el-input>
      </el-form-item>
      <el-form-item :label='$lang.address + ":"' prop="domain">
        <el-input :placeholder="$lang.enter_address" v-model="linkForm.domain"></el-input>
      </el-form-item>
      <el-form-item :label='$lang.tag + ":"' prop="link_tag">
        <el-input :placeholder="$lang.please_enter_tag" v-model="linkForm.link_tag"></el-input>
      </el-form-item>
      <el-form-item :label='$lang.state + ":"'>
        <el-switch :inactive-value="0" :active-value="1" v-model="linkForm.is_open"></el-switch>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" @click='handleEditLink("linkRef")'>{{ $lang.confirm }}</el-button>
      <el-button @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 8842 in js/MenuManage~31ecd969.de60f2fe.js:1:11869
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var a = __adminRender0,
    r = __adminStaticRenderFns0;
  n("b0c0");
  n("a9e3");
  var l = n("a27e");
  function s(e) {
    return Object(l["a"])({
      url: "menus/allLinks",
      method: "GET",
      params: e
    });
  }
  function o(e) {
    return Object(l["a"])({
      url: "menus/saveLinks",
      method: "POST",
      data: e
    });
  }
  function u(e) {
    return Object(l["a"])({
      url: "menus/deleteLinks?id=".concat(e),
      method: "POST"
    });
  }
  var c = {
      metaInfo: {
        title: window.zjmf_cw_lang.friendly_link
      },
      name: "Friendly_Link",
      data: function () {
        var e = this,
          t = function (t, n, a) {
            /^(?:http(s)?:\/\/)?[\w.-]+(?:\.[\w\.-]+)+[\w\-\._~:/?#[\]@!\$&'\*\+,;=.]+$/.test(n) ? a() : a(new Error(e.$lang.the_address_begin_with_http));
          };
        return {
          tableLoading: !1,
          dialogVisible: !1,
          formData: {
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sort: "desc"
          },
          total: void 0,
          tableData: [],
          linkForm: {
            id: "",
            name: "",
            domain: "",
            link_tag: "",
            is_open: 0
          },
          linkRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_link_name,
              trigger: "blur"
            }],
            domain: [{
              required: !0,
              message: this.$lang.please_enter_link_address,
              trigger: "blur"
            }, {
              validator: t,
              trigger: "blur"
            }],
            link_tag: [{
              required: !0,
              message: this.$lang.please_enter_link_tag,
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {
        this.getData();
      },
      methods: {
        async getData() {
          this.tableLoading = true;
          const {data} = await s(this.formData);
          if (200 !== data.status) return this.$message.error(data.msg);
          this.tableLoading = false;
          this.tableData = data.data.list;
          this.total = data.data.count;
        },
        handleSizeChange: function (e) {
          this.formData.limit = e, this.getData();
        },
        handleCurrentChange: function (e) {
          this.formData.page = e, this.getData();
        },
        handleLinkClosed: function (e) {
          this.$refs[e].resetFields(), this.linkForm.id = void 0, this.linkForm.name = void 0, this.linkForm.domain = void 0, this.linkForm.link_tag = void 0, this.linkForm.is_open = 0;
        },
        handleIsEditLink: function (e) {
          this.linkForm.id = e.id, this.linkForm.name = e.name, this.linkForm.domain = e.domain, this.linkForm.link_tag = e.link_tag, this.linkForm.is_open = e.is_open, this.dialogVisible = !0;
        },
        handleEditLink: function (form) {
          this.$refs[form].validate(async valid => {
            if (!valid) return false;
            const {data} = await o(this.linkForm);
            if (200 !== data.status) return this.$message.error(data.msg);
            this.getData();
            this.dialogVisible = false;
            this.$message({
              message: "".concat(this.linkForm.id ? this.$lang.link_modified_successful : this.$lang.link_add_successful),
              type: "success"
            });
          });
        },
        async handleDeleteLink(id) {
          const action = await this.$confirm(this.$lang.action_will_delete_link, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).catch(error => error);
          if ("confirm" != action) return this.$message.info(this.$lang.canceled);
          const {data} = await u(id);
          if (200 !== data.status) return this.$message.error(data.msg);
          this.$message({message: this.$lang.successfully_delete, type: "success"});
          this.getData();
        }
      }
    },
    d = c,
    m = (n("33f6"), n("2877")),
    g = Object(m["a"])(d, a, r, !1, null, "4fe6e918", null);
  t["default"] = g.exports;
}
</script>
