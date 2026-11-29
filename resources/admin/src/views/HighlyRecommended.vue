<template>
<div>
  <h2>强烈推荐</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col :span="24">
      <span class="search-mobile">
        <el-button size="small" type="primary" @click="dialogVis">添加应用</el-button>
        <el-input class="mr-10 ml-10" style="width: 200px" size="small" @keyup.enter.native="getData" v-model="search.keywords">
          <el-button slot="append" icon="el-icon-search" @click="getData"></el-button>
        </el-input>
      </span>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
      <span v-if="!(tableData.length || tableLoading)">暂无数据</span>
    </div>
    <el-table-column prop="app_recommend_order" label="排序" sortable="" width="80" align="center"></el-table-column>
    <el-table-column prop="app_recommend_lock" label="锁定状态" sortable="" width="110" align="center">
      <template slot-scope="{ row: r }">
        <i v-if="1 === r.app_recommend_lock" class="el-icon-circle-check yes-icon"></i>
        <i v-if="0 === r.app_recommend_lock" class="el-icon-circle-check no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column prop="uuid" label="应用标识" sortable="" width="150"></el-table-column>
    <el-table-column prop="nickname" label="开发者昵称" sortable=""></el-table-column>
    <el-table-column prop="name" label="应用名称" sortable=""></el-table-column>
    <el-table-column prop="info" label="应用简述" sortable=""></el-table-column>
    <el-table-column prop="type_zh" label="应用类型" sortable="" width="110"></el-table-column>
    <el-table-column v-if='"2" === $route.query.appstatus' prop="update_time" label="提交时间" sortable="">
      <template slot-scope="{ row: r }">
        <span>{{ r.update_time ? $moment(1e3 * r.update_time).format("YYYY-MM-DD HH:mm") : $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="pay_type_zh" label="出售价格/方式" sortable="" width="160">
      <template slot-scope="{ row: r }">
        <div v-if='"onetime" === r.pay_type'>&#32;{{ r.currency.prefix }}{{ r.pricing[r.pay_type] }}{{ r.currency.suffix }}</div>
        <div v-if='"recurring" === r.pay_type'>
          <div v-if="r.pricing.annually">年付:{{ r.currency.prefix }}{{ r.pricing.annually }}{{ r.currency.suffix }}&#32;</div>
          <div v-if="r.pricing.monthly">月付:{{ r.currency.prefix }}{{ r.pricing.monthly }}{{ r.currency.suffix }}&#32;</div>
        </div>
        <div class="second-row">{{ r.pay_type_zh }}</div>
      </template>
    </el-table-column>
    <el-table-column label="操作" :width='"1" === $route.query.appstatus ? "80" : "135"' align="center">
      <template slot-scope="{ row: r }">
        <el-button class="span-primary" size="small" type="text" @click="editCommentHandleClick(r)">编辑</el-button>
        <el-button class="span-danger" size="small" type="text" @click="deleteCommentHandleClick(r)">删除</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :title='highFormData.id ? "修改排序" : "添加推荐应用"' :visible="highDialog" width="500px" @update:visible="highDialog = $event" @close="commentDialogClose">
    <el-form ref="editCommentRef" :model="highFormData" label-width="120px">
      <el-form-item label="应用标识" prop="uuid" :rules='[{   required: true,   message: "应用标识不能为空",   trigger: "blur" }]'>
        <el-input :style='{   width: "260px" }' size="small" placeholder="请输入" :disabled="Boolean(highFormData.id)" v-model="highFormData.uuid"></el-input>
      </el-form-item>
      <el-form-item label="排序" prop="order" :rules='[{   required: true,   message: "排序不能为空",   trigger: "blur" }]'>
        <el-input-number :style='{   width: "260px" }' size="small" :controls="false" :precision="0" v-model="highFormData.order"></el-input-number>
      </el-form-item>
      <el-form-item label="是否锁定">
        <el-switch :active-value="1" :inactive-value="0" v-model="highFormData.lock"></el-switch>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="highDialog = false">取 消</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="editCommentSubmit">发布</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 843e3 in js/highlyRecommended~31ecd969.06aa65e6.js:1:643
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    i = a("8bd6"),
    s = {
      metaInfo: function () {
        return {
          title: window.zjmf_cw_lang.highly_recommend
        };
      },
      data: function () {
        return {
          tableLoading: !1,
          search: {
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0,
          highDialog: !1,
          btnLoading: !1,
          highFormData: {
            uuid: "",
            id: "",
            order: 1,
            lock: 1
          }
        };
      },
      filters: {
        statusFilter: function (e) {
          switch (e) {
            case 0:
              return "未审核";
            case 1:
              return "审核通过";
            case 2:
              return "审核未通过";
            case 3:
              return "已删除";
          }
        }
      },
      methods: {
        dialogVis: function () {
          Object.assign(this.highFormData, this.$options.data().highFormData), this.highDialog = !0;
        },
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(i["r"])(e.search);
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData = r.data.products, e.total = r.data.count), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        deleteCommentHandleClick: function (e) {
          var t = this;
          this.$confirm("确定删除该推荐？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["g"])({
                    id: e.id
                  });
                case 2:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.getData(), t.$message.success(n.msg));
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        editCommentHandleClick: function (e) {
          this.highFormData.uuid = e.uuid, this.highFormData.id = e.id, this.highFormData.order = e.app_recommend_order, this.highFormData.lock = e.app_recommend_lock, this.highDialog = !0;
        },
        commentDialogClose: function () {
          this.$refs.editCommentRef.clearValidate();
        },
        editCommentSubmit: function () {
          var e = this;
          this.$refs.editCommentRef.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n, o, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (!e.highFormData.id) {
                      t.next = 12;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 6, Object(i["o"])(e.highFormData);
                  case 6:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.highDialog = !1, e.getData(), e.$message.success(n.msg)), t.next = 19;
                    break;
                  case 12:
                    return e.btnLoading = !0, t.next = 15, Object(i["a"])(e.highFormData);
                  case 15:
                    o = t.sent, s = o.data, e.btnLoading = !1, 200 !== s.status ? e.$message.error(s.msg) : (e.highDialog = !1, e.getData(), e.$message.success(s.msg));
                  case 19:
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
      },
      created: function () {
        this.getData();
      }
    },
    l = s,
    c = (a("ef32"), a("2877")),
    u = Object(c["a"])(l, r, n, !1, null, "a8de3c40", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-a8de3c40">
@media screen and (max-width:768px) {
  .search-mobile {
    margin-top: 10px;
    display: inline-block;
  }
}
</style>
