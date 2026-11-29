<template>
<div>
  <h2>评论审核</h2>
  <el-divider></el-divider>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
      <span v-if="!(tableData.length || tableLoading)">暂无数据</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
    <el-table-column prop="username" label="用户" sortable="" width="120"></el-table-column>
    <el-table-column prop="name" label="应用名称" sortable="" width="150"></el-table-column>
    <el-table-column prop="type" label="应用类型" sortable="" width="110">
      <template slot-scope="{ row: r }">
        <span>{{ _f("typeFilter")(r.type) }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="content" label="评论语" sortable=""></el-table-column>
    <el-table-column prop="score" label="星级" sortable="" width="100px" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ r.score }}星</span>
      </template>
    </el-table-column>
    <el-table-column prop="status_zh" label="状态" sortable="" width="80" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ _f("statusFilter")(r.status) }}</span>
      </template>
    </el-table-column>
    <el-table-column v-if='"2" === $route.query.appstatus' prop="update_time" label="提交时间" sortable="">
      <template slot-scope="{ row: r }">
        <span>{{ r.update_time ? $moment(1e3 * r.update_time).format("YYYY-MM-DD HH:mm") : $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column label="操作" :width='"1" === $route.query.appstatus ? "80" : "135"' align="center">
      <template slot-scope="{ row: r }">
        <el-button v-if="0 === r.status" class="span-success" size="small" type="text" @click="checkComment(r, 1)">通过</el-button>
        <el-button v-if="0 === r.status" class="span-danger" size="small" type="text" @click="checkComment(r, 2)">驳回</el-button>
        <el-button class="span-primary" size="small" type="text" @click="editComment(r)">编辑</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog title="编辑评论" :visible="commentDialogVis" width="500px" @update:visible="commentDialogVis = $event" @close="commentDialogClose">
    <el-form ref="editComment" :model="editCommentFormData" label-width="120px">
      <el-form-item label="评论" prop="content" :rules='[{   required: true,   message: "评论内容不能为空",   trigger: "blur" }]'>
        <el-input :style='{   width: "260px" }' type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" placeholder="请输入" v-model="editCommentFormData.content"></el-input>
      </el-form-item>
      <el-form-item label="星级" prop="content">
        <el-rate style="margin-top: 10px" void-icon-class="el-icon-star-on" v-model="editCommentFormData.score"></el-rate>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="commentDialogVis = false">取 消</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="editCommentSubmit">发布</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 1b4c in js/commentList~31ecd969.71a2a73d.js:1:258
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("a9e3"), n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    s = n("8bd6"),
    i = {
      metaInfo: function () {
        return {
          title: window.zjmf_cw_lang.comment_review
        };
      },
      data: function () {
        return {
          tableLoading: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0,
          commentDialogVis: !1,
          btnLoading: !1,
          editCommentFormData: {
            id: 0,
            content: "",
            score: 1
          }
        };
      },
      filters: {
        typeFilter: function (t) {
          switch (t) {
            case "finance":
              return "魔方财务";
            case "zjmf_cloud":
              return "魔方云";
            case "zjmf_dcim":
              return "DCIM";
          }
        },
        statusFilter: function (t) {
          switch (t) {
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
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(s["c"])(t.search);
                case 3:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.tableData = r.data.evaluation, t.total = r.data.count), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (t, e, n) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        checkComment: function (t, e) {
          var n = this;
          1 === e ? this.$confirm("确定是否审核通过？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            n.checkApp(t.id, e);
          }).catch(function () {}) : 2 === e && this.$prompt("请输入驳回原因", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            inputPattern: /^[\s\S]*.*[^\s][\s\S]*$/,
            inputErrorMessage: "请输入原因"
          }).then(function (r) {
            n.checkApp(t.id, e, r.value);
          }).catch(function () {
            n.$message.info("取消输入");
          });
        },
        checkApp: function (t, e, n) {
          var r = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var o, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(s["f"])({
                    id: t,
                    status: e,
                    reason: n
                  });
                case 2:
                  o = a.sent, i = o.data, 200 !== i.status ? r.$message.error(i.msg) : (r.$message.success(i.msg), r.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editComment: function (t) {
          this.editCommentFormData.id = t.id, this.editCommentFormData.content = t.content, this.editCommentFormData.score = parseInt(t.score), this.commentDialogVis = !0;
        },
        commentDialogClose: function () {
          this.$refs.editComment.resetFields(), this.$refs.editComment.clearValidate();
        },
        editCommentSubmit: function () {
          var t = this;
          this.$refs.editComment.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (n) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return t.btnLoading = !0, e.next = 5, Object(s["n"])(t.editCommentFormData);
                  case 5:
                    r = e.sent, a = r.data, t.btnLoading = !1, 200 !== a.status ? t.$message.error(a.msg) : (t.getData(), t.$message.success(a.msg), t.commentDialogVis = !1);
                  case 9:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = i,
    u = (n("031a"), n("2877")),
    l = Object(u["a"])(c, r, a, !1, null, "e8967678", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-e8967678">
@media screen and (max-width:768px) {
  .search-mobile {
    margin-top: 10px;
    display: inline-block;
  }
}
</style>
