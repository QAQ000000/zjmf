<template>
<div class="knowledge-base">
  <h2>知识库管理</h2>
  <div style="margin-bottom: 10px">
    <el-button type="primary" size="small" :loading="createLoading" @click="createCate">创建知识库</el-button>
  </div>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="title" label="标题"></el-table-column>
    <el-table-column prop="level_view_name" label="分类"></el-table-column>
    <el-table-column prop="keywords" label="关键字"></el-table-column>
    <el-table-column prop="type_name" label="类型"></el-table-column>
    <el-table-column prop="address" label="管理" width="200">
      <template slot-scope="{ row: n }">
        <div>
          <el-button type="text" size="small" @click="editRow(n)">编辑</el-button>
          <el-button type="text" size="small" @click="deleteRow(n)">删除</el-button>
        </div>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title='editFlag ? "编辑知识库" : "创建知识库"' :visible="showCreateDialog" width="30%" :before-close="handleClose" @update:visible="showCreateDialog = $event">
    <el-form ref="form" :rules="rules" :model="formData" label-width="80px">
      <el-form-item label="标题" prop="title">
        <el-input size="small" placeholder="请输入标题" v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item label="分类" prop="link_cause">
        <TreeSelect :style='{   width: "100%" }' :defaultExpandAll="false" leaf="" :filterable="true" :props="defaultProps" :data="cateData" nowrap="" @change="changeTreeHandler" v-model="formData.link_cause"></TreeSelect>
      </el-form-item>
      <el-form-item label="关键字" prop="keyword">
        <el-input size="small" placeholder="请输入关键字，多个用 ',' 隔开" v-model="formData.keyword"></el-input>
      </el-form-item>
      <el-form-item label="类型" prop="type">
        <el-select style="width: 100%" size="small" placeholder="请选择类型" v-model="formData.type">
          <el-option v-for="e in typeOptions" :key="e.id" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="回复" prop="reply">
        <el-input size="small" type="textarea" :rows="5" placeholder="请输入回复" v-model="formData.reply"></el-input>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" :loading="submitLoading" @click="createCateSubmit">确 定</el-button>
      <el-button @click="handleClose">取 消</el-button>
    </span>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<div class="wl-tree-select" :style='{   width: width + "px" }'>
  <el-popover placement="bottom" :width="width" :trigger="trigger" :disabled="disabled" transition="fade-in" v-model="options_show">
    <el-scrollbar class="wl-treeselect-popover">
      <el-input v-if="filterable" :size="size" :placeholder="$lang.please_input_key_words" v-model="filterText"></el-input>
      <el-tree ref="tree-select" class="wl-options-tree" highlight-current="" :data="selfData" :props="selfProps" :node-key="nodeKey" :show-checkbox="checkbox" :check-strictly="checkStrictly" :filter-node-method="filterNode" :default-checked-keys="checked_keys" :default-expand-all="defaultExpandAll" :check-on-click-node="checkOnClickNode" :expand-on-click-node="expandOnClickNode" :default-expanded-keys="defaultExpandedKeys" @check="handleCheckChange" @node-click="treeItemClick">
        <template slot-scope="{ node: __slotField0, data: n }">
          <div :class='"tree-item-disabled-" + n.is_display'>&#32;{{ n.name }}&#32;</div>
        </template>
      </el-tree>
    </el-scrollbar>
    <div class="selected-box" :class='[{   "wl-disabled": disabled,   "no-wrap": nowrap }, sizeClass]' slot="reference">
      <div class="tag-box">
        <div v-show="selecteds.length &gt; 0">
          <template v-if="collapseTags">
            <el-tag class="wl-select-tag" closable="" :size="size" :title="collapseTagsItem[selfProps.label]" @close="tabClose(collapseTagsItem[nodeKey])">{{ collapseTagsItem[selfProps.label] }}</el-tag>
            <el-tag v-if="selecteds.length &gt; 1" class="wl-select-tag" :size="size">+{{ selecteds.length - 1 }}</el-tag>
          </template>
          <template v-else>
            <el-tag v-for="t in selecteds" :key="t[nodeKey]" class="wl-select-tag" closable="" :size="size" :title="t[selfProps.label]" @close="tabClose(t[nodeKey])">{{ t[selfProps.label] }}</el-tag>
          </template>
        </div>
        <p v-show="selecteds.length == 0" class="wl-placeholder-box">&#32;{{ placeholder }}&#32;</p>
      </div>
      <div class="icon-box">
        <transition name="fade-rotate" mode="out-in">
          <i v-if="options_show" key="btm" class="el-icon-arrow-up"></i>
          <i v-else key="top" class="el-icon-arrow-down"></i>
        </transition>
      </div>
    </div>
  </el-popover>
</div>
</legacy-template>

<script>
// Baseline module cc46 in js/knowledgeBase~f71cff67.e99b7d18.js:1:3983
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    s = __adminStaticRenderFns0,
    r = __adminRender1,
    l = __adminStaticRenderFns1,
    o = (a("4de4"), a("c975"), a("d81d"), a("a9e3"), a("5530")),
    i = a("b452"),
    c = {
      name: "WlTreeSelect",
      data: function () {
        return {
          selecteds: [],
          options_show: !1,
          checked_keys: [],
          guid: "00000000-0000-0000-0000-000000000000",
          filterText: ""
        };
      },
      props: {
        data: {
          type: Array,
          default: function () {
            return [];
          }
        },
        props: {
          type: Object,
          default: function () {
            return {};
          }
        },
        nodeKey: {
          type: String,
          default: "id"
        },
        value: [String, Number, Array, Object],
        checkbox: {
          type: Boolean,
          default: !1
        },
        collapseTags: {
          type: Boolean,
          default: !1
        },
        leaf: {
          type: Boolean,
          default: !1
        },
        width: String,
        trigger: {
          type: String,
          default: "click"
        },
        disabled: {
          type: Boolean,
          default: !1
        },
        nowrap: {
          type: Boolean,
          default: !1
        },
        noCheckedClose: {
          type: Boolean,
          default: !1
        },
        placeholder: {
          type: String,
          default: function () {
            return this.$lang.please_choose;
          }
        },
        size: {
          type: String,
          default: "medium"
        },
        defaultExpandAll: {
          type: Boolean,
          default: !0
        },
        defaultExpandedKeys: {
          type: Array,
          default: function () {
            return [];
          }
        },
        filterable: {
          type: Boolean,
          default: !1
        },
        filterFnc: Function,
        checkStrictly: {
          type: Boolean,
          default: !1
        },
        expandOnClickNode: {
          type: Boolean,
          default: !1
        },
        checkOnClickNode: {
          type: Boolean,
          default: !1
        }
      },
      model: {
        prop: "value",
        event: "change"
      },
      mounted: function () {},
      methods: {
        handleCheckChange: function (e, t) {
          var a = t.checkedKeys,
            n = this.$refs["tree-select"].getCheckedNodes(this.leaf);
          this.selecteds = n, this.$emit("change", n), 0 === a.length && this.noCheckedClose && (this.options_show = !1);
        },
        treeItemClick: function (e, t) {
          this.checkbox || 1 != e.is_display && (this.selecteds = [e], this.options_show = !1, this.$emit("change", this.selecteds));
        },
        tabClose: function (e) {
          this.disabled || (this.checkbox ? (this.$refs["tree-select"].setChecked(e, !1, !0), this.selecteds = this.$refs["tree-select"].getCheckedNodes(), 0 === this.selecteds.length && this.noCheckedClose && (this.options_show = !1)) : (this.selecteds = [], this.$refs["tree-select"].setCurrentKey(null), this.options_show = !1), this.$emit("change", this.selecteds));
        },
        clear: function () {
          this.selecteds = [];
        },
        chaeckDefaultValue: function (e) {
          var t = this;
          if (!e || Array.isArray(e) && 0 === e.length) {
            if (this.selecteds = [], !this.checkbox) return;
            return this.checked_keys = [], void this.$nextTick(function () {
              t.$refs["tree-select"].setCheckedKeys([]);
            });
          }
          if (this.checkbox) {
            var a = i["DataType"].isObject(e[0]) ? e.map(function (e) {
              return e[t.nodeKey];
            }) : e;
            return this.$set(this, "checked_keys", a), void this.$nextTick(function () {
              t.selecteds = t.$refs["tree-select"].getCheckedNodes(t.leaf);
            });
          }
          var n = Array.isArray(e) ? e[0] : e;
          i["DataType"].isObject(n) ? (this.selecteds = [n], this.$nextTick(function () {
            t.$refs["tree-select"].setCurrentNode(n);
          })) : this.$nextTick(function () {
            t.$refs["tree-select"].setCurrentKey(n);
            var e = t.$refs["tree-select"].getCurrentNode();
            t.selecteds = e ? [e] : [];
          });
        },
        closeOptions: function () {
          this.options_show = !1;
        },
        filterNode: function (e, t) {
          return this.filterFnc ? this.filterFnc(e, t) : !e || -1 !== t[this.selfProps.label].indexOf(e);
        }
      },
      watch: {
        value: {
          handler: function (e) {
            this.chaeckDefaultValue(e);
          },
          immediate: !0
        },
        filterText: function (e) {
          this.$refs["tree-select"].filter(e);
        }
      },
      computed: {
        selfData: function () {
          return this.data;
        },
        selfProps: function () {
          return Object(o["a"])({
            label: "name",
            children: "children",
            disabled: function (e) {
              return e.disabled;
            }
          }, this.props);
        },
        sizeClass: function () {
          var e = "size-medium";
          switch (this.size) {
            case "medium":
              e = "size-medium";
              break;
            case "small":
              e = "size-small";
              break;
            case "default":
              e = "size-default";
              break;
            case "mini":
              e = "size-mini";
              break;
            default:
              e = "size-medium";
              break;
          }
          return e;
        },
        collapseTagsItem: function () {
          return this.selecteds[0] || {};
        }
      }
    },
    u = c,
    d = (a("32bf"), a("2877")),
    f = Object(d["a"])(u, r, l, !1, null, null, null),
    p = f.exports,
    h = a("26476"),
    m = {
      components: {
        TreeSelect: p
      },
      data: function () {
        return {
          cateData: [],
          defaultProps: {
            children: "son",
            label: "name",
            value: "id",
            disabled: "is_display"
          },
          editFlag: !1,
          showCreateDialog: !1,
          submitLoading: !1,
          createLoading: !1,
          tableData: [],
          formData: {
            title: void 0,
            link_cause: void 0,
            keyword: void 0,
            type: void 0,
            reply: void 0
          },
          typeOptions: [],
          rules: {
            title: [{
              required: !0,
              message: "请输入标题",
              trigger: "blur"
            }],
            link_cause: [{
              required: !0,
              message: "请选择分类",
              trigger: "blur"
            }],
            keyword: [{
              required: !0,
              message: "请输入关键词",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择类型",
              trigger: "blur"
            }],
            reply: [{
              required: !0,
              message: "请输入回复",
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {},
      mounted: function () {
        this.getData();
      },
      methods: {
        editRow: function (e) {
          var t = this;
          this.currentId = e.id, this.editFlag = !0, Object(h["g"])().then(function (a) {
            200 === a.data.status && (t.cateData = a.data.data, Object(h["j"])({
              id: e.id
            }).then(function (e) {
              200 === e.data.status && (t.typeOptions = e.data.data.type, t.formData.title = e.data.data.data.title, t.formData.link_cause = e.data.data.data.link_cause, t.formData.type = e.data.data.data.type, t.formData.keyword = e.data.data.data.keywords, t.formData.reply = e.data.data.data.reply, t.showCreateDialog = !0);
            }));
          });
        },
        deleteRow: function (e) {
          var t = this;
          this.$confirm("将删除该知识库, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            Object(h["i"])({
              id: e.id
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.getData());
            });
          }).catch(function () {});
        },
        getData: function () {
          var e = this;
          Object(h["k"])().then(function (t) {
            200 === t.data.status && (e.tableData = t.data.data);
          });
        },
        changeTreeHandler: function (e) {
          this.formData.link_cause = e[0].id;
        },
        handleClose: function () {
          this.formData = {
            title: void 0,
            link_cause: void 0,
            keyword: void 0,
            type: void 0,
            reply: void 0
          }, this.showCreateDialog = !1;
        },
        createCate: function () {
          var e = this;
          this.createLoading = !0, this.editFlag = !1, this.currentId = !1, Object(h["h"])().then(function (t) {
            200 === t.data.status && (e.typeOptions = t.data.data.type);
          }), Object(h["g"])().then(function (t) {
            200 === t.data.status && (e.cateData = t.data.data);
          }), this.createLoading = !1, this.showCreateDialog = !0;
        },
        createCateSubmit: function () {
          var e = this;
          this.$refs["form"].validate(function (t) {
            if (t) if (e.editFlag) {
              var a = e.formData,
                n = a.title,
                s = a.type,
                r = a.keyword,
                l = a.link_cause,
                o = a.reply,
                i = {
                  title: n,
                  type: s,
                  keyword: r,
                  link_cause: l,
                  reply: o,
                  id: e.currentId
                };
              e.submitLoading = !0, Object(h["p"])(i).then(function (t) {
                200 === t.data.status && (e.$message.success(t.data.msg), e.handleClose(), e.getData()), e.submitLoading = !1;
              });
            } else e.submitLoading = !0, Object(h["o"])(e.formData).then(function (t) {
              200 === t.data.status && (e.$message.success(t.data.msg), e.handleClose(), e.getData()), e.submitLoading = !1;
            });
          });
        }
      },
      computed: {},
      watch: {}
    },
    g = m,
    b = Object(d["a"])(g, n, s, !1, null, "4987f698", null);
  t["default"] = b.exports;
}
</script>
