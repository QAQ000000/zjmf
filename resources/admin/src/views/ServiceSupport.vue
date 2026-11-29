<template>
<div class="service_support">
  <div style="display: flex; justify-content: space-between; align-items: center">
    <h2 style="display: inline-block">{{ $lang.file_packet }}</h2>
    <el-button v-if="isMobile" type="primary" size="mini" @click="addGroup">{{ $lang.new_grouping }}</el-button>
  </div>
  <template v-if="isMobile">
    <el-tabs @tab-click="handleClick" v-model="groupID">
      <el-tab-pane v-for="(t, n) in pageData.level_data" :key='n + "a"' :label="t.name.toString()" :name="t.id.toString()">
        <div class="groupInfo">
          <span style="font-size: 14px; color: #333">{{ t.description }}</span>
          <el-dropdown trigger="click" @command="handleCommand($event, t)">
            <span>
              <el-button icon="el-icon-setting" circle=""></el-button>
            </span>
            <el-dropdown-menu slot="dropdown">
              <el-dropdown-item command="editGroup">{{ $lang.edit_grouping }}</el-dropdown-item>
              <el-dropdown-item command="toTop">{{ $lang.moved_the_top }}</el-dropdown-item>
              <el-dropdown-item command="toBottom">{{ $lang.moved_the_bottom }}</el-dropdown-item>
              <el-dropdown-item v-if="0 !== n" command="moveUp">{{ $lang.move_up }}</el-dropdown-item>
              <el-dropdown-item v-if="pageData.level_data.length - 1 !== n" command="moveDown">{{ $lang.move_down }}</el-dropdown-item>
              <el-dropdown-item command="del">{{ $lang.delete }}</el-dropdown-item>
            </el-dropdown-menu>
          </el-dropdown>
        </div>
      </el-tab-pane>
    </el-tabs>
  </template>
  <div class="box">
    <div v-show="!isMobile" class="file--group">
      <div class="file--group_head">
        <span class="file--group_title">{{ $lang.file_packet }}</span>
        <el-button type="primary" size="mini" @click="addGroup">{{ $lang.new_grouping }}</el-button>
      </div>
      <ul class="group_ul">
        <li v-for="(t, n) in pageData.level_data" :key="n" class="group_li" :class="{   active: groupID == t.id }">
          <el-tooltip class="item" :disabled='"" === t.description' effect="light" :content="t.description" placement="right">
            <span class="group_li_name" @click="changeGroup(t)">&#32;{{ t.name }}&#32;{{ 0 === t.file_count ? "" : "(" + t.file_count + ")" }}&#32;<span style="color: #999">{{ 1 === t.hidden ? $lang.conceal_two : "" }}</span></span>
          </el-tooltip>
          <el-dropdown @command="handleCommand($event, t)">
            <span>
              <i class="el-icon-more li_more"></i>
            </span>
            <el-dropdown-menu slot="dropdown">
              <el-dropdown-item command="editGroup">{{ $lang.edit_grouping }}</el-dropdown-item>
              <el-dropdown-item command="toTop">{{ $lang.moved_the_top }}</el-dropdown-item>
              <el-dropdown-item command="toBottom">{{ $lang.moved_the_bottom }}</el-dropdown-item>
              <el-dropdown-item v-if="0 !== n" command="moveUp">{{ $lang.move_up }}</el-dropdown-item>
              <el-dropdown-item v-if="pageData.level_data.length - 1 !== n" command="moveDown">{{ $lang.move_down }}</el-dropdown-item>
              <el-dropdown-item command="del">{{ $lang.delete }}</el-dropdown-item>
            </el-dropdown-menu>
          </el-dropdown>
        </li>
      </ul>
    </div>
    <div class="file--table">
      <div class="file--group_head">
        <span class="file--group_title">{{ $lang.file_list }}</span>
        <el-button type="primary" size="mini" @click="goFile">{{ $lang.add_file }}</el-button>
      </div>
      <el-table style="width: 100%" :data="pageData.files" @selection-change="handleSelectionChange">
        <div slot="empty">
          <span v-if="!pageData.files.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(pageData.files.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column type="selection"></el-table-column>
        <el-table-column prop="title" :label="$lang.file_name">
          <template slot-scope="{ row: n }">
            <el-link @click="goEdit(n)">{{ n.title }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="description" :label="$lang.describe"></el-table-column>
        <el-table-column prop="type" :label="$lang.file_type" width="110" align="center"></el-table-column>
        <el-table-column prop="clientsonly" :label="$lang.need_to_log_to" width="90" align="center">
          <template slot-scope="{ row: t }">
            <span>
              <i v-if="1 === t.clientsonly" class="el-icon-circle-check yes-icon"></i>
              <i v-else class="el-icon-circle-close no-icon"></i>
            </span>
          </template>
        </el-table-column>
        <el-table-column prop="productdownload" :label="$lang.request_to_buy" width="90" align="center">
          <template slot-scope="{ row: t }">
            <span>
              <i v-if="1 === t.productdownload" class="el-icon-circle-check yes-icon "></i>
              <i v-else class="el-icon-circle-close no-icon"></i>
            </span>
          </template>
        </el-table-column>
        <el-table-column prop="hidden" :label="$lang.conceal" width="90" align="center">
          <template slot-scope="{ row: t }">
            <span>
              <i v-if="1 === t.hidden" class="el-icon-circle-check yes-icon "></i>
              <i v-else class="el-icon-circle-close no-icon"></i>
            </span>
          </template>
        </el-table-column>
        <el-table-column prop="downloads" :label="$lang.download_count" width="90" align="center"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.create_time" width="145" align="center">
          <template slot-scope="{ row: n }">
            <div>&#32;{{ n.create_time ? $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm:ss") : "-" }}&#32;</div>
          </template>
        </el-table-column>
      </el-table>
      <el-row style="margin-top: 15px">
        <el-button size="small" type="danger" :disabled="0 === delFileArr.length" @click="delFile">{{ $lang.remove }}</el-button>
      </el-row>
    </div>
  </div>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="diaVis" :title="isAdd ? $lang.add_a_group : $lang.edit_grouping" @update:visible="diaVis = $event" @open="onOpen" @close="onClose">
    <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="auto">
      <el-form-item :label="$lang.classify_name" prop="name">
        <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_classify_name" clearable="" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.classify_describe" prop="description">
        <el-input :style='{   width: "100%" }' :maxlength="40" show-word-limit="" :placeholder="$lang.enter_classify_describe" v-model="formData.description"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.whether_to_hide" prop="hidden">
        <el-switch :active-value="1" :inactive-value="0" v-model="formData.hidden"></el-switch>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 4374 in js/ServiceSupport~f71cff67.0527eed5.js:1:118
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    i = __adminStaticRenderFns0,
    r = (a("4160"), a("159b"), a("96cf"), a("1da1")),
    o = a("6671"),
    s = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.file_packet
      },
      data: function () {
        return {
          tableLoading: !1,
          activeName: "",
          isMobile: !1,
          clientWidth: document.body.clientWidth,
          isAdd: !1,
          idEdit: !1,
          diaVis: !1,
          pageData: {
            level_data: [],
            files: []
          },
          groupID: 0,
          delFileArr: [],
          formData: {
            id: 0,
            name: void 0,
            description: void 0,
            hidden: 0
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_classify_name,
              trigger: "blur"
            }],
            description: []
          }
        };
      },
      created: function () {
        var e = this;
        return Object(r["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, e.getDownloadList();
              case 2:
                "add" !== e.$store.state.fileOp && "edit" !== e.$store.state.fileOp ? e.groupID = e.pageData.level_data.length > 0 ? e.pageData.level_data[0].id : 0 : e.groupID = e.$store.state.fileGroupId;
              case 3:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      mounted: function () {
        window.addEventListener("resize", this.resize);
      },
      methods: {
        handleClick: function (e) {
          this.getDownloadList();
        },
        resize: function () {
          this.clientWidth = document.body.clientWidth;
        },
        delFile: function () {
          var e = this;
          this.$confirm(this.$lang.remove_tick_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            var t = [];
            e.delFileArr.forEach(function (e) {
              t.push(e.id);
            }), Object(o["c"])(t).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.delFileArr = [], e.getDownloadList());
            }).then(function () {
              e.active = e.pageData.level_data.length > 0 ? e.pageData.level_data[0].id : 0;
            });
          }).catch(function () {});
        },
        goEdit: function (e) {
          this.$router.push({
            name: "File",
            query: {
              id: this.groupID,
              wid: e.id,
              type: "edit"
            }
          });
        },
        goFile: function () {
          this.groupID ? this.$router.push({
            name: "File",
            query: {
              id: this.groupID,
              type: "add"
            }
          }) : this.$message.error(this.$lang.please_select_category_and_add);
        },
        handleSelectionChange: function (e) {
          this.delFileArr = e;
        },
        handleCommand: function (e, t) {
          "editGroup" === e ? this.editGroup(t.id) : "del" === e ? this.delGroup(t.id) : "toTop" === e ? this.toTop(t.id, 1) : "toBottom" === e ? this.toTop(t.id, 2) : "moveUp" === e ? this.moveUp(t.id, 3) : "moveDown" === e && this.moveDown(t.id, 4);
        },
        moveUp: function (e, t) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function n() {
            var i, r, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  if (i = {
                    id: e,
                    type: t,
                    pre_id: a.getPreId(e)
                  }, -1 !== i.pre_id) {
                    n.next = 3;
                    break;
                  }
                  return n.abrupt("return");
                case 3:
                  return n.next = 5, Object(o["j"])(i);
                case 5:
                  r = n.sent, s = r.data, 200 !== s.status ? a.$message.error(s.msg) : (a.$message.success(s.msg), a.reload());
                case 8:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        moveDown: function (e, t) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function n() {
            var i, r, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  if (i = {
                    id: e,
                    type: t,
                    pre_id: a.getNextId(e)
                  }, -1 !== i.pre_id) {
                    n.next = 3;
                    break;
                  }
                  return n.abrupt("return");
                case 3:
                  return n.next = 5, Object(o["j"])(i);
                case 5:
                  r = n.sent, s = r.data, 200 !== s.status ? a.$message.error(s.msg) : (a.$message.success(s.msg), a.reload());
                case 8:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        toTop: function (e, t) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function n() {
            var i, r, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return i = {
                    id: e,
                    type: t
                  }, n.next = 3, Object(o["j"])(i);
                case 3:
                  r = n.sent, s = r.data, 200 !== s.status ? a.$message.error(s.msg) : (a.$message.success(s.msg), a.reload());
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        getNextId: function (e) {
          for (var t = this.pageData.level_data, a = 0; a < t.length; a++) {
            var n = t[a];
            if (n.id === e) return a + 1 === t.length ? (this.$message.error(this.$lang.last_one), -1) : t[a + 1].id;
          }
        },
        getPreId: function (e) {
          for (var t = this.pageData.level_data, a = 0; a < t.length; a++) {
            var n = t[a];
            if (n.id === e) return a < 1 ? (this.$message.error(this.$lang.first_one), -1) : t[a - 1].id;
          }
        },
        delGroup: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_classify_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(o["d"])(e).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.groupID = 0, t.reload());
            });
          }).catch(function () {});
        },
        editGroup: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var n, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isEdit = !0, a.next = 3, Object(o["f"])(e);
                case 3:
                  if (n = a.sent, i = n.data, 200 === i.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(i.msg), a.abrupt("return");
                case 8:
                  t.formData = i.data.cats_data, t.diaVis = !0;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        addGroup: function () {
          this.isAdd = !0, this.diaVis = !0;
        },
        onOpen: function () {},
        onClose: function () {
          this.diaVis = !1, this.isAdd = !1, this.isEdit = !1, this.$refs.elForm.resetFields();
        },
        close: function () {
          this.diaVis = !1, this.isAdd = !1, this.isEdit = !1, this.$refs.elForm.resetFields(), this.$emit("update:diaVis", !1);
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(r["a"])(regeneratorRuntime.mark(function t(a) {
              var n, i, r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    if (!e.isAdd) {
                      t.next = 10;
                      break;
                    }
                    return t.next = 5, Object(o["b"])(e.formData);
                  case 5:
                    n = t.sent, i = n.data, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.onClose(), e.groupID = 0, e.getDownloadList()), t.next = 16;
                    break;
                  case 10:
                    if (!e.isEdit) {
                      t.next = 16;
                      break;
                    }
                    return t.next = 13, Object(o["g"])(e.formData);
                  case 13:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.onClose(), e.groupID = 0, e.getDownloadList());
                  case 16:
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
        changeGroup: function (e) {
          this.groupID = e.id, this.getDownloadList(e.id);
        },
        getDownloadList: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var n, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.tableLoading = !0, e || (t.groupID = t.$store.state.fileGroupId), a.next = 4, Object(o["h"])(t.groupID);
                case 4:
                  if (n = a.sent, i = n.data, 200 === i.status) {
                    a.next = 9;
                    break;
                  }
                  return t.$message.error(i.msg), a.abrupt("return");
                case 9:
                  t.pageData = i.data, t.tableLoading = !1;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      computed: {},
      watch: {
        "pageData.level_data.length": {
          handler: function (e) {
            "add" === this.$store.state.fileOp || "edit" === this.$store.state.fileOp ? this.groupID = this.$store.state.fileGroupId : e > 0 && 0 !== this.$store.state.fileGroupId && (this.groupID = this.pageData.level_data[0].id);
          },
          immediate: !0
        },
        clientWidth: {
          handler: function (e) {
            this.clientWidth = document.body.clientWidth, this.isMobile = e < 750;
          },
          immediate: !0
        }
      },
      beforeDestroy: function () {
        this.$store.commit("fileGroupId", 0), this.$store.commit("setFileOp", "");
      }
    },
    l = s,
    c = (a("d606"), a("2877")),
    d = Object(c["a"])(l, n, i, !1, null, "49594bc8", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-49594bc8">
::v-deep {
  outline: none;
}
.active {
  background: #e9f2ff;
}
.box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.box .file--group_title {
  font-size: 16px;
  color: #333;
  font-weight: 700;
}
.file--group_head {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  padding-right: 15px;
  margin-bottom: 10px;
}
.file--group {
  position: relative;
  -webkit-box-flex: 0;
  -ms-flex-positive: 0;
  flex-grow: 0;
  -ms-flex-negative: 0;
  flex-shrink: 0;
  -ms-flex-preferred-size: 200px;
  flex-basis: 200px;
}
.file--group:after {
  content: "";
  display: block;
  width: 1px;
  height: 100vh;
  background-color: #f1f1f1;
  position: absolute;
  right: 0;
  top: 0;
}
.file--group .group_ul {
  padding: 0;
}
.file--group .group_li {
  max-width: 200px;
  list-style: none;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  padding-right: 10px;
  height: 30px;
}
.file--group .group_li:hover {
  background-color: #f5f7fa;
}
.file--group .group_li .group_li_name {
  display: inline-block;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  cursor: pointer;
  font-size: 13px;
}
.file--group .group_li .group_li_name:hover {
  color: #2e53e9;
  -webkit-box-shadow: inset 0 -1px 0 #2e53e9;
  box-shadow: inset 0 -1px 0 #2e53e9;
}
.file--group .group_li .li_more {
  visibility: hidden;
  cursor: pointer;
}
.file--group .group_li:hover .li_more {
  visibility: visible;
}
.file--table {
  padding-left: 10px;
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
}
@media screen and (max-width:600px) {
  .file--table {
    width: 100% !important;
  }
}
.groupInfo {
  padding-bottom: 10px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.no-icon,.yes-icon {
  cursor: default;
}
</style>
