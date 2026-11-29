<template>
<div class="menu-manage" style="overflow: auto">
  <h2>{{ formData.name }}</h2>
  <el-divider></el-divider>
  <el-form :inline="true" :model="formData" label-width="100px">
    <el-form-item :label="$lang.name_navigation" prop="name">
      <el-input :style='{   width: "260px" }' size="small" maxlength="15" :placeholder="$lang.enter_name_navigation" clearable="" v-model="formData.name"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.navigation_type" prop="type">&#32;{{ formData.type }}&#32;</el-form-item>
  </el-form>
  <el-tree :data="treeData" :empty-text="emptyText" :props="treeProps" node-key="id" default-expand-all="" draggable="" :allow-drop="allowDrop" :allow-drag="allowDrag" @node-drag-start="handleDragStart" @node-drag-enter="handleDragEnter" @node-drag-leave="handleDragLeave" @node-drag-over="handleDragOver" @node-drag-end="handleDragEnd" @node-drop="handleDrop">
    <span slot-scope="{ node: n, data: r }" class="custom-tree-node">
      <div class="tree-item">
        <span class="tree-icon">
          <i v-if="r.fa_icon" :class='r.fa_icon + " menu-icon"'></i>
        </span>
        <span :class='r.is_display ? "ml-10 icon-label menu-item-label-disabled" : "ml-10 icon-label"'>{{ n.label + (r.other_name || "") }}</span>
        <span class="ml-10 tip">{{ r.nav_type_name }}</span>
        <i v-if="1 != r.is_display" class="ml-10 el-icon-edit blue" @click="function () {   return changeName(n, r); }"></i>
        <i v-if="1 != r.is_display" class="ml-10 el-icon-remove-outline blue" @click="function () {   return remove(n, r); }"></i>
      </div>
    </span>
  </el-tree>
  <div class="add-box">
    <i class="el-icon-circle-plus-outline" @click="addMenu"></i>
  </div>
  <div class="btn-box">
    <el-button size="small" type="primary" :loading="btnLoading" @click="saveChange">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="cancelChange">{{ $lang.cancel_changes }}</el-button>
  </div>
  <el-dialog :before-close="handleClose" :title="editFlag ? $lang.edit_page : $lang.add_page" :visible="dialogVisible" width="50%" @update:visible="dialogVisible = $event" @close="dialogClose">
    <el-form ref="addForm" :model="addData" :rules="addRules" :label-width="labelWidth">
      <el-form-item :label='$lang.name_designation + "："' prop="name">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="addData.name"></el-input>
          </el-col>
          <el-col :span="4">
            <el-checkbox class="ml-10" :true-label="1" :false-label="0" v-model="addData.muti">{{ $lang.support_multiple_language }}</el-checkbox>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="addData.muti" :label="$lang.multilingual" prop="lang">
        <el-row v-for="item in addedLangList" :key="item.key">
          <el-col v-if="addData.muti" :span="15">
            <span class="multTitle">{{ item.label }}：</span>
            <el-input style="width: 70%" size="small" maxlength="30" :placeholder="$lang.please_enter_name" clearable="" v-model="item.value"></el-input>
            <i class="ml-5 el-icon-remove-outline blue ft-16 cp" @click="deleteLang(item)"></i>
          </el-col>
        </el-row>
        <el-row v-if="addData.muti" class="mult-lang">
          <i class="el-icon-circle-plus-outline ft-18 green cp" @click="addLang"></i>
          <el-form-item v-if="addData.muti &amp;&amp; showLang" prop="language">
            <span slot="label">&#32;{{ $lang.language_select }}&#32;</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.support_system_language }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
            <el-select style="width: 76%" size="small" :placeholder="$lang.select_language" @change="changeLang" v-model="language">
              <el-option v-for="(a, t, n) in languageList" :key="n" :label="a" :value="t"></el-option>
            </el-select>
          </el-form-item>
        </el-row>
      </el-form-item>
      <el-form-item :label='$lang.type + "："' prop="type">
        <el-row>
          <el-col :span="15">
            <el-select style="width: 100%" size="small" :placeholder="$lang.select_page_type" :disabled="editFlag" @change="changeType" v-model="addData.type">
              <el-option v-for="(a, t) in typeOptions" :key="t" :label="a" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="0 == addData.type" :label='$lang.built_in_page + "："' prop="url">
        <el-row>
          <el-col :span="15">
            <el-select style="width: 100%" size="small" :placeholder="$lang.built_in_page_tip" v-model="addData.url">
              <el-option v-for="(a, t, n) in sysTpl" :key="n" :label="a" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="3 == addData.type" :label='$lang.address + "："' prop="url">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="addData.url"></el-input>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="4 == addData.type" :label='$lang.template + "："' prop="url">
        <el-row>
          <el-col :span="15">
            <el-select style="width: 100%" size="small" :placeholder="$lang.template_tip" v-model="addData.url">
              <el-option v-for="(a, t, n) in allTpl" :key="n" :label="a" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="3 == addData.type || 4 == addData.type" :label='$lang.tag + "："' prop="tag">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" :placeholder="$lang.please_enter_tag" clearable="" v-model="addData.tag"></el-input>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addData.type" :label='$lang.primary_group + "："' prop="name">
        <el-row>
          <el-col :span="3">
            <el-select style="width: 85px" size="small" v-model="addData.custom">
              <el-option v-for="(a, t) in customList" :key="t" :label="a.label" :value="a.value"></el-option>
            </el-select>
          </el-col>
          <el-col v-if='"other" == addData.custom' :span="12">
            <el-select style="width: 100%" size="small" multiple="" :placeholder="$lang.please_select_the_first_level_group" v-model="addData.relid">
              <el-option v-for="(a, t, n) in topGroups" :key="n" :label="a" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="2 == addData.type" :label='$lang.goods + "："' prop="name">
        <el-row>
          <el-col :span="3">
            <el-select style="width: 85px" size="small" v-model="addData.custom">
              <el-option v-for="(a, t) in customList" :key="t" :label="a.label" :value="a.value"></el-option>
            </el-select>
          </el-col>
          <el-col v-if='"other" == addData.custom' :span="12">
            <el-select style="width: 100%" size="small" multiple="" :placeholder="$lang.please_select_goods" v-model="addData.relid">
              <el-option v-for="(a, t, n) in groups" :key="n" :label="a" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" :loading="confirmLoading" @click="addConfirm">{{ $lang.confirm }}</el-button>
      <el-button @click="cancel">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module e7a1 in js/CreateMenuWww~31ecd969.9c2d3448.js:1:6889
export default function (a, t, e) {
  "use strict";

  e.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    l = (e("4de4"), e("c740"), e("4160"), e("a434"), e("b0c0"), e("159b"), e("96cf"), e("1da1")),
    i = e("c5a1"),
    d = e("019f3"),
    s = {
      components: {},
      data: function () {
        return {
          menu_type: "",
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          zjmf_cw_license_type: sessionStorage.getItem("zjmf_cw_license_type"),
          templatePageList: {},
          addData: {
            name: "",
            type: void 0,
            url: "",
            tag: "",
            custom: "all",
            relid: [],
            muti: 0
          },
          confirmLoading: !1,
          showLang: !1,
          del_ids: [],
          language: "",
          languageList: [],
          languageListClone: {},
          addedLangList: [],
          editFlag: !1,
          editId: "",
          emptyText: this.$lang.loading + "...",
          ids: [],
          dialogVisible: !1,
          btnLoading: !1,
          showIcon: !0,
          menuId: this.$route.query.menuId ? this.$route.query.menuId : "",
          defaultProps: {
            children: "son",
            label: "name",
            value: "id",
            disabled: "is_display"
          },
          treeProps: {
            label: "name",
            children: "son"
          },
          formData: {
            name: "",
            type: ""
          },
          pageData: [],
          treeData: [],
          addRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.select_page_type,
              trigger: "change"
            }]
          },
          typeOptions: [],
          customList: [{
            label: "全部",
            value: "all"
          }, {
            label: "自定义",
            value: "other"
          }],
          allTpl: {},
          groups: {},
          sysTpl: {},
          topGroups: {}
        };
      },
      created: function () {
        this.getLanguage();
      },
      mounted: function () {
        this.getData(), this.getOptions();
      },
      watch: {},
      methods: {
        deleteLang: function (a) {
          this.addedLangList = this.addedLangList.filter(function (t) {
            return t.key !== a.key;
          }), this.languageList[a.key] = a.label, this.$forceUpdate();
        },
        changeLang: function () {
          for (var a in this.languageList) if (a === this.language) {
            var t = {
              key: a,
              label: this.languageList[a],
              value: ""
            };
            this.addedLangList.push(t), delete this.languageList[a], this.language = "", this.$forceUpdate();
          }
          this.showLang = !1;
        },
        addLang: function () {
          this.showLang = !this.showLang;
        },
        getLanguage: function (a) {
          var t = this;
          Object(i["j"])().then(function (e) {
            if (200 === !e.data.status) t.$message.error(e.data.msg);else if (t.languageList = e.data.data, t.languageListClone = Object(d["a"])(e.data.data), a) for (var n in a.lang) delete t.languageList[n], t.$forceUpdate();
          });
        },
        getOptions: function () {
          var a = this;
          Object(i["h"])().then(function (t) {
            200 == t.data.status && (a.allTpl = t.data.data.all_tpl, a.groups = t.data.data.groups, a.sysTpl = t.data.data.sys_tpl, a.topGroups = t.data.data.topGroups);
          });
        },
        changeType: function (a) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.addData.url = "", t.addData.custom = "all", t.addData.relid = [], t.addData.tag = "", t.$refs.addForm.clearValidate();
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getType: function () {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var e, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["n"])({
                    menu_type: a.menu_type
                  });
                case 2:
                  e = t.sent, n = e.data, 200 !== n.status ? a.$message.error(n.msg) : a.typeOptions = n.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getData: function () {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var e, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["k"])({
                    menu_id: a.menuId
                  });
                case 2:
                  e = t.sent, n = e.data, 200 !== n.status ? a.$message.error(n.msg) : (a.menu_type = n.data.type, a.formData.name = n.data.name, a.formData.type = n.data.cn_name, a.treeData = n.data.nav_list || [], sessionStorage.setItem("formData", JSON.stringify(a.formData)), sessionStorage.setItem("treeData", JSON.stringify(a.treeData)), a.dialogVisible = !1, n.data.nav_list.length || (a.emptyText = a.$lang.no_data), a.getType());
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dialogClose: function () {
          this.$refs.addForm.resetFields();
        },
        handleClose: function (a) {
          a();
        },
        addConfirm: function () {
          var a = this;
          this.$refs.addForm.validate(function (t) {
            if (t) {
              var e = {};
              if (a.addedLangList.forEach(function (a) {
                e[a.key] = a.value;
              }), a.editFlag) a.mapTree(a.treeData), a.saveChange();else if (0 == a.addData.type) {
                var n = {
                  name: a.addData.name,
                  type: a.addData.type,
                  url: a.addData.url,
                  menu_type: a.menu_type
                };
                Object(i["d"])(n).then(function (t) {
                  if (200 == t.data.status) {
                    var n = {
                      id: t.data.data,
                      pid: a.menuId,
                      url: a.addData.url,
                      name: a.addData.name,
                      nav_type: a.addData.type,
                      nav_type_name: a.typeOptions[a.addData.type],
                      order: "0",
                      lang: e,
                      muti: a.addData.muti
                    };
                    a.treeData.push(n), a.dialogVisible = !1, a.addData = {
                      name: "",
                      type: void 0,
                      url: "",
                      tag: "",
                      custom: "all",
                      relid: [],
                      muti: 0
                    }, a.saveChange();
                  }
                });
              } else if (1 == a.addData.type) {
                var r = {
                  name: a.addData.name,
                  type: a.addData.type,
                  custom: a.addData.custom,
                  relid: a.addData.relid,
                  url: "",
                  menu_type: a.menu_type
                };
                Object(i["d"])(r).then(function (t) {
                  if (200 == t.data.status) {
                    var n = {
                      id: t.data.data,
                      pid: a.menuId,
                      url: "",
                      name: a.addData.name,
                      nav_type: a.addData.type,
                      nav_type_name: a.typeOptions[a.addData.type],
                      order: "0",
                      lang: e,
                      muti: a.addData.muti,
                      custom: a.addData.custom,
                      relid: a.addData.relid,
                      menu_type: a.menu_type
                    };
                    a.treeData.push(n), a.dialogVisible = !1, a.addData = {
                      name: "",
                      type: void 0,
                      url: "",
                      tag: "",
                      custom: "all",
                      relid: [],
                      muti: 0
                    }, a.saveChange();
                  }
                });
              } else if (2 == a.addData.type) {
                var l = {
                  name: a.addData.name,
                  type: a.addData.type,
                  custom: a.addData.custom,
                  relid: a.addData.relid,
                  url: "",
                  menu_type: a.menu_type
                };
                Object(i["d"])(l).then(function (t) {
                  if (200 == t.data.status) {
                    var n = {
                      id: t.data.data,
                      pid: a.menuId,
                      url: "",
                      name: a.addData.name,
                      nav_type: a.addData.type,
                      nav_type_name: a.typeOptions[a.addData.type],
                      order: "0",
                      lang: e,
                      muti: a.addData.muti,
                      custom: a.addData.custom,
                      relid: a.addData.relid,
                      menu_type: a.menu_type
                    };
                    a.treeData.push(n), a.dialogVisible = !1, a.addData = {
                      name: "",
                      type: void 0,
                      url: "",
                      tag: "",
                      custom: "all",
                      relid: [],
                      muti: 0
                    }, a.saveChange();
                  }
                });
              } else if (3 == a.addData.type) {
                var d = {
                  name: a.addData.name,
                  type: a.addData.type,
                  url: a.addData.url,
                  tag: a.addData.tag,
                  menu_type: a.menu_type
                };
                Object(i["d"])(d).then(function (t) {
                  if (200 == t.data.status) {
                    var n = {
                      id: t.data.data,
                      pid: a.menuId,
                      name: a.addData.name,
                      nav_type: a.addData.type,
                      nav_type_name: a.typeOptions[a.addData.type],
                      order: "0",
                      lang: e,
                      muti: a.addData.muti,
                      url: a.addData.url,
                      tag: a.addData.tag,
                      menu_type: a.menu_type
                    };
                    a.treeData.push(n), a.dialogVisible = !1, a.addData = {
                      name: "",
                      type: void 0,
                      url: "",
                      tag: "",
                      custom: "all",
                      relid: [],
                      muti: 0
                    }, a.saveChange();
                  }
                });
              } else if (4 == a.addData.type) {
                var s = {
                  name: a.addData.name,
                  type: a.addData.type,
                  url: a.addData.url,
                  tag: a.addData.tag,
                  menu_type: a.menu_type
                };
                Object(i["d"])(s).then(function (t) {
                  if (200 == t.data.status) {
                    var n = {
                      id: t.data.data,
                      pid: a.menuId,
                      name: a.addData.name,
                      nav_type: a.addData.type,
                      nav_type_name: a.typeOptions[a.addData.type],
                      order: "0",
                      lang: e,
                      muti: a.addData.muti,
                      url: a.addData.url,
                      tag: a.addData.tag,
                      menu_type: a.menu_type
                    };
                    a.treeData.push(n), a.dialogVisible = !1, a.addData = {
                      name: "",
                      type: void 0,
                      url: "",
                      tag: "",
                      custom: "all",
                      relid: [],
                      muti: 0
                    }, a.saveChange();
                  }
                });
              }
            }
          });
        },
        cancel: function () {
          this.dialogVisible = !1;
        },
        trasnLang: function (a) {
          for (var t in this.languageListClone) if (t == a) return this.languageListClone[t];
        },
        changeName: function (a, t) {
          for (var e in this.getLanguage(t), this.editFlag = !0, this.editId = t.id, this.addData.type = parseInt(t.nav_type), this.addData.muti = t.muti, this.addedLangList = [], this.dialogVisible = !0, this.addData.name = t.name, this.showLang = !1, t.lang) {
            var n = {
              key: e,
              label: this.trasnLang(e),
              value: t.lang[e]
            };
            this.addedLangList.push(n);
          }
          0 === parseInt(t.nav_type) && (this.addData.url = t.url), 1 === parseInt(t.nav_type) && (this.addData.custom = t.custom, this.addData.relid = t.relid), 2 === parseInt(t.nav_type) && (this.addData.custom = t.custom, this.addData.relid = t.relid), 3 === parseInt(t.nav_type) && (this.addData.url = t.url, this.addData.tag = t.tag), 4 === parseInt(t.nav_type) && (this.addData.url = t.url, this.addData.tag = t.tag);
        },
        mapTree: function (a) {
          var t = this;
          a.forEach(function (a) {
            if (a.id !== t.editId) a.son && a.son.length > 0 && t.mapTree(a.son);else {
              var e = {};
              switch (t.addData.type) {
                case 0:
                  a.name = t.addData.name, a.muti = t.addData.muti, a.url = t.addData.url, t.addedLangList.forEach(function (a) {
                    e[a.key] = a.value;
                  }), a.lang = e;
                  break;
                case 1:
                  a.custom = t.addData.custom, a.relid = t.addData.relid, a.name = t.addData.name, a.muti = t.addData.muti, t.addedLangList.forEach(function (a) {
                    e[a.key] = a.value;
                  }), a.lang = e;
                  break;
                case 2:
                  a.name = t.addData.name, a.custom = t.addData.custom, a.relid = t.addData.relid, a.muti = t.addData.muti, t.addedLangList.forEach(function (a) {
                    e[a.key] = a.value;
                  }), a.lang = e;
                  break;
                case 3:
                  a.name = t.addData.name, a.muti = t.addData.muti, a.url = t.addData.url, a.tag = t.addData.tag, t.addedLangList.forEach(function (a) {
                    e[a.key] = a.value;
                  }), a.lang = e;
                  break;
                case 4:
                  a.name = t.addData.name, a.muti = t.addData.muti, a.url = t.addData.url, a.tag = t.addData.tag, t.addedLangList.forEach(function (a) {
                    e[a.key] = a.value;
                  }), a.lang = e;
                  break;
                default:
                  break;
              }
            }
          });
        },
        cancelChange: function () {
          sessionStorage.getItem("formData") && (this.formData = JSON.parse(sessionStorage.getItem("formData"))), sessionStorage.getItem("treeData") && (this.treeData = JSON.parse(sessionStorage.getItem("treeData")));
        },
        handleChanged: function (a) {},
        addMenu: function () {
          this.getLanguage(), this.addedLangList = [], this.editFlag = !1, this.addData = {
            name: "",
            type: void 0,
            url: "",
            tag: "",
            custom: "all",
            relid: [],
            muti: 0
          }, this.dialogVisible = !0;
        },
        saveChange: function () {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var e, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a.treeData.forEach(function (a) {
                    a.pid = "0";
                  }), e = {
                    del_ids: a.del_ids,
                    menu_id: a.menuId,
                    menu_name: a.formData.name,
                    nav_list: a.treeData
                  }, a.confirmLoading = !0, a.btnLoading = !0, t.next = 6, Object(i["s"])(e);
                case 6:
                  n = t.sent, r = n.data, 200 !== r.status ? (a.$message.error(r.msg), a.confirmLoading = !1, a.btnLoading = !1) : (a.$message.success(r.msg), a.confirmLoading = !1, a.btnLoading = !1, a.getData());
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleDragStart: function (a, t) {},
        handleDragEnter: function (a, t, e) {},
        handleDragLeave: function (a, t, e) {},
        handleDragOver: function (a, t, e) {},
        handleDragEnd: function (a, t, e, n) {},
        handleDrop: function (a, t, e, n) {},
        remove: function (a, t) {
          var e = a.parent,
            n = e.data.son || e.data,
            r = n.findIndex(function (a) {
              return a.id === t.id;
            });
          n.splice(r, 1), this.deepMapTree(t), this.$message.success(this.$lang.successfully_delete);
        },
        deepMapTree: function (a) {
          var t = this,
            e = [];
          Array.isArray(a) ? e = a : e.push(a), e.forEach(function (a) {
            t.del_ids.push(a.id), a.son && a.son.length > 0 && t.deepMapTree(a.son);
          });
        },
        allowDrop: function (a, t, e) {
          return 1 != t.data.nav_type && 2 != t.data.nav_type && !t.data.is_display;
        },
        allowDrag: function (a) {
          return !a.data.is_display;
        }
      }
    },
    o = s,
    u = (e("3591"), e("2877")),
    c = Object(u["a"])(o, n, r, !1, null, "06c06bea", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-06c06bea">
::v-deep .el-tree-node__children {
  min-width: 460px;
}
.btn-box {
  margin-top: 30px;
}
.blue {
  color: #2f54ae;
}
.tip {
  display: inline-block;
  font-size: 14px;
  color: rgba(0,0,0,.2);
  width: 90px;
}
.menu-icon {
  color: rgba(0,0,0,.4);
}
.tree-item {
  height: 36px;
  border: 1px solid #dcdfe6;
  line-height: 36px;
  padding: 0 10px;
}
.icon-label {
  display: inline-block;
  min-width: 210px;
  font-size: 14px;
}
.tree-icon {
  display: inline-block;
  width: 15px;
}
.add-box {
  margin: 30px;
}
.add-box i {
  font-size: 30px;
  cursor: pointer;
  color: #03a93a;
}
.add-icon-icon {
  font-size: 20px;
  cursor: pointer;
  margin-left: 5px;
  color: #2f54ae;
}
.ft-18 {
  font-size: 18px;
}
.ft-16 {
  font-size: 16px;
}
.green {
  color: #03a93a;
}
.cp {
  cursor: pointer;
}
.multTitle {
  display: inline-block;
  width: 60px;
}
.mult-lang {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.mult-lang .el-icon-circle-plus-outline {
  line-height: 40px;
}
.mult-lang .el-form-item {
  width: 62%;
}
.mult-lang::v-deep .el-form-item__label {
  width: 89px !important;
  padding: 0;
}
.mult-lang::v-deep .el-form-item__content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.mult-lang::v-deep .el-input {
  width: 92%;
  margin-left: 5px;
}
.input-tip {
  color: #798494;
  line-height: 25px;
  margin: 0;
}
.fr {
  float: right;
}
</style>
