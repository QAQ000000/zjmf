<template>
<div>
  <el-button size="small" type="primary" @click="openDia">{{ $lang.upload }}</el-button>
  <el-row class="mt-20">
    <el-col>
      <el-table style="width: 100%" :data="tableData" tooltip-effect="light" @sort-change="changeSort">
        <el-table-column prop="name" :label="$lang.attachment_name" sortable="" show-overflow-tooltip="">
          <template slot-scope="{ row: r }">
            <el-link @click="download(r.id)">{{ r.name }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.upload_time" width="135" align="center" sortable="">
          <template slot-scope="{ row: a }">&#32;{{ 0 === a.create_time ? "-" : $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
        </el-table-column>
        <el-table-column prop="user_nickname" :label="$lang.upload_people" sortable=""></el-table-column>
        <el-table-column prop="downame" :label="$lang.file_name" sortable="" show-overflow-tooltip=""></el-table-column>
        <el-table-column prop="remarks" :label="$lang.remarks" sortable="" show-overflow-tooltip=""></el-table-column>
        <el-table-column :label="$lang.operate" width="120" align="center">
          <template slot-scope="{ row: r }">
            <el-button class="span-primary" type="text" size="small" icon="el-icon-edit" @click="editRow(r.id)">{{ $lang.edit }}</el-button>
            <el-button class="span-danger" type="text" size="small" icon="el-icon-circle-close" @click="delRow(r.id)">{{ $lang.delete }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getUserDown" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="addDiaVis" :title="isEdit ? $lang.edit : $lang.add" width="500px" @update:visible="addDiaVis = $event" @open="onOpen">
    <el-row :gutter="15" :span="23">
      <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="auto">
        <el-form-item v-if="!isEdit" :label="$lang.select_attachment" prop="field105">
          <span slot="label"><span style="color: #f00; display: inline-block; margin-right: 5px">*</span>{{ $lang.select_attachment }}&#32;</span>
          <el-upload ref="field105" :on-success="onSuccess" :on-remove="onRemove" :on-exceed="onExceed" :limit="1" :data="{   uid: $route.query.id }" :action="field105Action" :before-upload="field105BeforeUpload" :file-list="upList" name="uploadfile">
            <el-button size="small" type="primary" icon="el-icon-upload">{{ $lang.click_upload }}</el-button>
          </el-upload>
        </el-form-item>
        <el-form-item :label="$lang.attachment_name" prop="name">
          <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_attached_name" clearable="" v-model="formData.name"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.remarks" prop="remarks">
          <el-input :style='{   width: "100%" }' type="textarea" :placeholder="$lang.enter_remarks" :maxlength="30" show-word-limit="" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="formData.remarks"></el-input>
        </el-form-item>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button @click="close">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module a505 in js/CustomerAnnex~31ecd969.97a1785b.js:1:636
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("b0c0"), a("a9e3"), a("ac1f"), a("841c")),
    i = a("a27e");
  function o(e) {
    return Object(i["a"])({
      url: "downloads/userdownlist",
      params: e
    });
  }
  function l(e) {
    return Object(i["a"])({
      url: "downloads/adduserfile",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(i["a"])({
      url: "downloads/userfilepage",
      params: e
    });
  }
  function c(e) {
    return Object(i["a"])({
      url: "downloads/saveuserfile",
      method: "post",
      params: e
    });
  }
  function d(e) {
    return Object(i["a"])({
      url: "downloads/userfile",
      method: "delete",
      data: e
    });
  }
  var m = {
      data: function () {
        var e = this,
          t = function (t, a, r) {
            0 === e.upList.length ? r(new Error(e.$lang.entet_upload_attachment)) : r();
          };
        return {
          isEdit: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC"
          },
          addDiaVis: !1,
          formData: {
            uid: void 0,
            name: void 0,
            remarks: void 0,
            filename: ""
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_attached_name,
              trigger: "blur"
            }],
            remarks: [],
            field105: [{
              validator: t,
              trigger: "blur"
            }]
          },
          field105Action: this.$baseUrl + "/downloads/uploaduserfile?uid=" + this.$route.query.id,
          upList: [],
          tableData: [],
          total: 0
        };
      },
      created: function () {
        this.getUserDown();
      },
      mounted: function () {},
      methods: {
        openDia: function () {
          var e = this;
          this.isEdit = !1, this.upList = [], this.$nextTick(function () {
            e.$refs.elForm.resetFields();
          }), this.addDiaVis = !0;
        },
        async download(e) {
          open(this.$baseUrl + "/downloads/getuserfile?id=" + e + "&uid=" + this.$route.query.id);
        },
        delRow: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            var a = {
              id: e
            };
            d(a).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.getUserDown());
            });
          }).catch(function () {});
        },
        async editRow(e) {
          this.isEdit = !0;
          this.addDiaVis = !0;
          const response = await u({id: e});
          const {data} = response;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.formData.name = data.data.name;
          this.formData.remarks = data.data.remarks;
          this.formData.id = e;
        },
        handleSizeChange() {
          this.search.page = 1;
          this.getUserDown();
        },
        changeSort: function (e) {
          "amount_in" !== e.prop && ("descending" === e.order ? (this.search.order = e.prop, this.search.sort = "DESC") : (this.search.order = e.prop, this.search.sort = "AESC"), this.getUserDown());
        },
        async getUserDown() {
          const response = await o({uid: this.$route.query.id});
          const {data} = response;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData = data.data;
          this.total = data.total;
        },
        onExceed: function () {
          this.$message.warning("单次文件最多上传一个");
        },
        onSuccess: function (e, t, a) {
          if (200 !== e.status) return this.$message.error(e.msg), this.formData.filename = "", void (this.upList = []);
          var r = {
            name: t.raw.name
          };
          this.upList.push(r), this.formData.filename = e.data.savename, this.formData.name = t.raw.name;
        },
        onRemove: function (e, t) {
          this.upList = [], this.formData.filename = "";
        },
        onOpen: function () {
          var e = this;
          this.$nextTick(function () {
            e.$refs.elForm.resetFields();
          }), this.formData.uid = this.$route.query.id;
        },
        close: function () {
          var e = this;
          this.addDiaVis = !1, this.upList = [], this.formData.filename = "", this.formData.uid = "", this.$nextTick(function () {
            e.$refs.elForm.resetFields();
          }), this.isEdit = !1;
        },
        handelConfirm() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return;
            if (this.isEdit) {
              const response = await c(this.formData);
              const {data} = response;
              if (200 !== data.status) return this.$message.error(data.data);
              this.$message.success(data.data);
            } else {
              const response = await l(this.formData);
              const {data} = response;
              if (200 !== data.status) return this.$message.error(data.data);
              this.$message.success(data.data);
            }
            this.getUserDown();
            this.close();
          });
        },
        field105BeforeUpload: function (e) {
          this.upList.length && this.$message.warning(this.$lang.upload_one);
          var t = e.size / 1024 / 1024 < 32;
          return t || this.$message.error(this.$lang.upload_exceed_32), t;
        }
      },
      computed: {},
      watch: {}
    },
    f = m,
    p = (a("f633"), a("2877")),
    h = Object(p["a"])(f, r, n, !1, null, "07a1a08f", null);
  t["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-07a1a08f">
::v-deep .el-upload-list__item {
  display: inline-block;
  width: auto;
}
</style>
