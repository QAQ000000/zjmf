<template>
<div>
  <el-input :style='{   width: "200px" }' placeholder="请搜索..." size="small" v-model="search.keywords">
    <el-button slot="append" icon="el-icon-search" @click="getData"></el-button>
  </el-input>
  <el-row class="mt-10">
    <el-col>
      <el-table style="width: 100%" :data="pageData.products">
        <div slot="empty">
          <span v-if="!pageData.products.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
          <span v-if="!(pageData.products.length || tableLoading)">暂无数据</span>
        </div>
        <el-table-column prop="app_hot_order" label="排序" width="60" align="center"></el-table-column>
        <el-table-column prop="app_hot_lock" label="锁定状态" width="80" align="center">
          <template slot-scope="{ row: a }">
            <i v-if="1 === a.app_hot_lock" class="el-icon-circle-check yes-icon"></i>
            <i v-if="0 === a.app_hot_lock" class="el-icon-circle-check no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column prop="uuid" label="应用标示"></el-table-column>
        <el-table-column prop="nickname" label="开发者昵称"></el-table-column>
        <el-table-column prop="name" label="应用名称"></el-table-column>
        <el-table-column prop="info" label="应用简述"></el-table-column>
        <el-table-column prop="type_zh" label="应用类型"></el-table-column>
        <el-table-column prop="create_time" label="提交时间" width="120" align="center">
          <template slot-scope="{ row: r }">&#32;{{ $moment(1e3 * r.create_time).format("YYYY-MM-DD") }}&#32;</template>
        </el-table-column>
        <el-table-column prop="pay_type_zh" label="出售价格/方式">
          <template slot-scope="{ row: a }">
            <div v-if='"onetime" === a.pay_type'>&#32;{{ a.currency.prefix }}{{ a.pricing[a.pay_type] }}{{ a.currency.suffix }}</div>
            <div v-if='"recurring" === a.pay_type'>
              <div v-if="a.pricing.annually"> 年付:{{ a.currency.prefix }}{{ a.pricing.annually }}{{ a.currency.suffix }}&#32;</div>
              <div v-if="a.pricing.monthly">月付:{{ a.currency.prefix }}{{ a.pricing.monthly }}{{ a.currency.suffix }}&#32;</div>
            </div>
            <div class="second-row">{{ a.pay_type_zh }}</div>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="60" align="center">
          <template slot-scope="{ row: a }">
            <el-button class="span-primary" type="text" size="small" @click="editItem(a)">编辑</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
  <el-dialog :visible="editVis" title="编辑" @update:visible="editVis = $event" @open="onOpen" @close="onClose">
    <el-row :gutter="15">
      <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="100px">
        <el-col :span="24">
          <el-form-item label="应用标示" prop="uuid">
            <el-input :style='{   width: "100%" }' disabled="" placeholder="请输入应用标示" clearable="" v-model="formData.uuid"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="18">
          <el-form-item label="排序" prop="order">
            <el-input-number :style='{   width: "100%" }' :min="1" :controls="false" placeholder="请输入排序" clearable="" v-model="formData.order"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :span="6">
          <el-form-item label="锁定" prop="lock">
            <el-switch :active-value="1" :inactive-value="0" v-model="formData.lock"></el-switch>
          </el-form-item>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="onClose">取消</el-button>
      <el-button size="small" type="primary" @click="handelConfirm">确定</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 6365 in js/hotApp~31ecd969.df7ae77a.js:1:184
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("a9e3"), r("ac1f"), r("841c"), r("96cf"), r("1da1")),
    l = r("8bd6"),
    i = {
      data: function () {
        return {
          tableLoading: !1,
          editVis: !1,
          total: 0,
          search: {
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          formData: {
            id: void 0,
            uuid: void 0,
            order: void 0,
            lock: 0
          },
          rules: {
            uuid: [{
              required: !0,
              message: "请输入应用标示",
              trigger: "blur"
            }],
            order: [{
              required: !0,
              message: "请输入排序",
              trigger: "blur"
            }],
            lock: [{
              required: !1,
              message: "请选择是否锁定",
              trigger: "blur"
            }]
          },
          pageData: {
            products: []
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      methods: {
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.editVis = !1;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return t.next = 4, Object(l["q"])(e.formData);
                  case 4:
                    if (a = t.sent, n = a.data, 200 === n.status) {
                      t.next = 9;
                      break;
                    }
                    return e.$message.error(n.msg), t.abrupt("return");
                  case 9:
                    e.$message.success(n.msg), e.onClose(), e.getData();
                  case 12:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        editItem: function (e) {
          this.formData.id = e.id, this.formData.uuid = e.uuid, this.formData.order = e.app_hot_order, this.formData.lock = e.app_hot_lock, this.editVis = !0;
        },
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(l["p"])(e.search);
                case 3:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 8:
                  e.pageData = a.data, e.total = a.data.count, e.tableLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    u = i,
    c = r("2877"),
    s = Object(c["a"])(u, a, n, !1, null, "40c7c0c8", null);
  t["default"] = s.exports;
}
</script>
