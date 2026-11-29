<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" label-width="30px">
      <el-row class="dragBox">
        <el-col v-for="(item, i) in classArr" :key="i" @mouseover.native="item.hover = true" @mouseleave.native="item.hover = false">
          <el-form-item label="" prop="">
            <div v-if="item.hover" slot="label">
              <i class="el-icon-rank cursor-grabbing mr-20"></i>
            </div>
            <el-input class="mr-10" style="width: 260px" size="small" :prefix-icon='item.fa_icon || "el-icon-menu"' v-model="item.groupname"></el-input>
            <el-popover placement="bottom-start" width="500" trigger="click">
              <IconSelect ref="iconSelect" @selected="selected($event, item)"></IconSelect>
              <i class="el-icon-menu cursor-pointer" style="position: absolute; left: 235px; top: 13px; color: #c0c4cc" slot="reference"></i>
            </el-popover>
            <i v-if="1 !== item.id &amp;&amp; 2 !== item.id &amp;&amp; 3 !== item.id" class="el-icon-remove opt-icon" @click="removeHandleClick(item.id, i)"></i>
            <i v-if="i === classArr.length - 1" class="el-icon-circle-plus opt-icon" @click="addHandleClick"></i>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
  <el-dialog :title="$lang.del_product_category" :visible="dialogVisible" width="30%" @update:visible="dialogVisible = $event">
    <span>{{ $lang.del_product_category_tips_text }}</span>
    <el-select class="mt-20" style="width: 100%" size="small" v-model="toid">
      <el-option v-for="(n, i) in modalClassArr" :key="i" :value="n.id" :label="n.groupname">{{ n.groupname }}</el-option>
    </el-select>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="deleteConfirm">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<div class="icon-body">
  <div class="icon-list">
    <span v-for="(n, i) in iconList" :key="i" class="mr-10 cursor-pointer" @click="selectedIcon(n)">
      <i :class="n"></i>
    </span>
  </div>
</div>
</legacy-template>

<script>
// Baseline module 99c0 in js/Class~31ecd969.68b5785d.js:1:588
export default function (e, n, o) {
  "use strict";

  o.r(n);
  var i = __adminRender0,
    c = __adminStaticRenderFns0,
    t = (o("4de4"), o("4160"), o("a434"), o("159b"), o("96cf"), o("1da1")),
    r = o("a494"),
    l = __adminRender1,
    a = __adminStaticRenderFns1,
    s = {
      name: "IconSelect",
      data: function () {
        return {
          iconList: ["el-icon-s-ticket", "el-icon-s-help", "el-icon-message-solid", "el-icon-remove-outline", "el-icon-document-add", "el-icon-user-solid", "el-icon-guide", "el-icon-goblet", "el-icon-s-flag", "el-icon-d-caret", "el-icon-caret-right", "el-icon-trophy", "el-icon-s-claim", "el-icon-office-building", "el-icon-location-information", "el-icon-s-data", "el-icon-monitor", "el-icon-files", "el-icon-cloudy", "el-icon-s-management", "el-icon-truck", "el-icon-ice-tea", "el-icon-knife-fork", "el-icon-chat-line-square", "el-icon-apple", "el-icon-pear", "el-icon-document-delete", "el-icon-baseball", "el-icon-zoom-in", "el-icon-download", "el-icon-heavy-rain", "el-icon-arrow-left", "el-icon-folder-add", "el-icon-warning", "el-icon-attract", "el-icon-video-camera", "el-icon-view", "el-icon-error", "el-icon-loading", "el-icon-coffee-cup", "el-icon-s-operation", "el-icon-headset", "el-icon-time", "el-icon-chat-square", "el-icon-orange", "el-icon-connection", "el-icon-mobile", "el-icon-bank-card", "el-icon-football", "el-icon-mobile-phone", "el-icon-remove", "el-icon-top", "el-icon-folder-checked", "el-icon-folder", "el-icon-warning-outline", "el-icon-aim", "el-icon-pie-chart", "el-icon-crop", "el-icon-zoom-out", "el-icon-copy-document", "el-icon-cpu", "el-icon-present", "el-icon-price-tag", "el-icon-sugar", "el-icon-table-lamp", "el-icon-video-camera-solid", "el-icon-printer", "el-icon-ship", "el-icon-data-analysis", "el-icon-caret-left", "el-icon-sunset", "el-icon-odometer", "el-icon-question", "el-icon-school", "el-icon-watch", "el-icon-unlock", "el-icon-document-checked", "el-icon-notebook-2", "el-icon-notebook-1", "el-icon-potato-strips", "el-icon-cloudy-and-sunny", "el-icon-refresh", "el-icon-wallet", "el-icon-user", "el-icon-circle-check", "el-icon-document-copy", "el-icon-thumb", "el-icon-watermelon", "el-icon-more", "el-icon-collection", "el-icon-bottom-right", "el-icon-s-release", "el-icon-smoking", "el-icon-picture-outline-round", "el-icon-picture-outline", "el-icon-map-location", "el-icon-sunrise", "el-icon-right", "el-icon-sort-up", "el-icon-s-cooperation", "el-icon-upload", "el-icon-medal-1", "el-icon-cherry", "el-icon-soccer", "el-icon-mouse", "el-icon-circle-plus", "el-icon-news", "el-icon-burger", "el-icon-goblet-square-full", "el-icon-more-outline", "el-icon-alarm-clock", "el-icon-check", "el-icon-moon", "el-icon-info", "el-icon-s-tools", "el-icon-add-location", "el-icon-sunrise-1", "el-icon-delete-location", "el-icon-ice-cream-round", "el-icon-circle-close", "el-icon-location-outline", "el-icon-fork-spoon", "el-icon-shopping-cart-full", "el-icon-top-left", "el-icon-tableware", "el-icon-light-rain", "el-icon-food", "el-icon-sort-down", "el-icon-location", "el-icon-finished", "el-icon-rank", "el-icon-suitcase", "el-icon-caret-top", "el-icon-discover", "el-icon-arrow-down", "el-icon-no-smoking", "el-icon-s-marketing", "el-icon-paperclip", "el-icon-postcard", "el-icon-s-shop", "el-icon-folder-opened", "el-icon-stopwatch", "el-icon-collection-tag", "el-icon-phone-outline", "el-icon-house", "el-icon-s-grid", "el-icon-chat-dot-square", "el-icon-sort", "el-icon-dish", "el-icon-plus", "el-icon-sold-out", "el-icon-video-pause", "el-icon-chat-line-round", "el-icon-d-arrow-left", "el-icon-video-play", "el-icon-share", "el-icon-chat-dot-round", "el-icon-key", "el-icon-data-line", "el-icon-goods", "el-icon-bicycle", "el-icon-service", "el-icon-menu", "el-icon-film", "el-icon-close-notification", "el-icon-mic", "el-icon-scissors", "el-icon-moon-night", "el-icon-star-on", "el-icon-medal", "el-icon-refresh-left", "el-icon-shopping-cart-2", "el-icon-s-platform", "el-icon-shopping-cart-1", "el-icon-set-up", "el-icon-data-board", "el-icon-lock", "el-icon-s-opportunity", "el-icon-upload2", "el-icon-wind-power", "el-icon-brush", "el-icon-c-scale-to-original", "el-icon-eleme", "el-icon-back", "el-icon-setting", "el-icon-s-fold", "el-icon-picture", "el-icon-arrow-right", "el-icon-delete", "el-icon-bell", "el-icon-goblet-full", "el-icon-chicken", "el-icon-success", "el-icon-hot-water", "el-icon-first-aid-kit", "el-icon-toilet-paper", "el-icon-message", "el-icon-basketball", "el-icon-camera", "el-icon-refrigerator", "el-icon-milk-tea", "el-icon-folder-delete", "el-icon-s-check", "el-icon-coin", "el-icon-platform-eleme", "el-icon-bottom-left", "el-icon-umbrella", "el-icon-s-home", "el-icon-suitcase-1", "el-icon-watch-1", "el-icon-open", "el-icon-place", "el-icon-dish-1", "el-icon-bangzhu", "el-icon-close", "el-icon-edit", "el-icon-box", "el-icon-male", "el-icon-arrow-up", "el-icon-refresh-right", "el-icon-sunny", "el-icon-star-off", "el-icon-date", "el-icon-female", "el-icon-phone", "el-icon-dessert", "el-icon-reading", "el-icon-search", "el-icon-camera-solid", "el-icon-folder-remove", "el-icon-sell", "el-icon-grape", "el-icon-s-finance", "el-icon-delete-solid", "el-icon-position", "el-icon-chat-round", "el-icon-goblet-square", "el-icon-full-screen", "el-icon-top-right", "el-icon-money", "el-icon-lollipop", "el-icon-edit-outline", "el-icon-help", "el-icon-lightning", "el-icon-circle-plus-outline", "el-icon-s-promotion", "el-icon-caret-bottom", "el-icon-coordinate", "el-icon-minus", "el-icon-discount", "el-icon-switch-button", "el-icon-s-open", "el-icon-partly-cloudy", "el-icon-ice-drink", "el-icon-s-unfold", "el-icon-coffee", "el-icon-ice-cream", "el-icon-water-cup", "el-icon-takeaway-box", "el-icon-s-order", "el-icon-turn-off-microphone", "el-icon-cold-drink", "el-icon-shopping-bag-2", "el-icon-shopping-bag-1", "el-icon-s-comment", "el-icon-bottom", "el-icon-turn-off", "el-icon-microphone", "el-icon-tickets", "el-icon-timer", "el-icon-ice-cream-square", "el-icon-trophy-1", "el-icon-s-custom", "el-icon-d-arrow-right", "el-icon-document-remove", "el-icon-receiving", "el-icon-s-goods", "el-icon-document", "el-icon-magic-stick", "el-icon-link"]
        };
      },
      methods: {
        selectedIcon: function (e) {
          this.$emit("selected", e), document.body.click();
        }
      },
      created: function () {}
    },
    u = s,
    d = (o("9ad9"), o("2877")),
    f = Object(d["a"])(u, l, a, !1, null, "e2a0b4ca", null),
    g = f.exports,
    p = o("aa47"),
    m = {
      data: function () {
        return {
          classArr: [],
          formData: {
            data: [{
              id: void 0,
              groupname: "",
              fa_icon: ""
            }]
          },
          btnLoading: !1,
          dialogVisible: !1,
          id: void 0,
          modalClassArr: [],
          toid: 1
        };
      },
      components: {
        IconSelect: g
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(t["a"])(regeneratorRuntime.mark(function n() {
            var o, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.classArr = [], n.next = 3, Object(r["A"])();
                case 3:
                  if (o = n.sent, i = o.data, 200 === i.status) {
                    n.next = 7;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 7:
                  (i.data || []).forEach(function (e) {
                    e.hover = !1;
                  }), e.classArr = i.data;
                case 9:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        selected: function (e, n) {
          n.fa_icon = e;
        },
        removeHandleClick: function (e, n) {
          var o = this;
          return Object(t["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  0 === e ? o.classArr.splice(n, 1) : (o.dialogVisible = !0, o.id = e, o.modalClassArr = o.classArr.filter(function (n) {
                    return n.id !== e;
                  }));
                case 1:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        deleteConfirm: function () {
          var e = this;
          return Object(t["a"])(regeneratorRuntime.mark(function n() {
            var o, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(r["B"])({
                    id: e.id,
                    type: 1,
                    toid: e.toid
                  });
                case 2:
                  o = n.sent, i = o.data, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.getData(), e.dialogVisible = !1);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        addHandleClick: function () {
          this.classArr.push({
            id: 0,
            groupname: "",
            fa_icon: "",
            hover: !1
          });
        },
        submitForm: function () {
          var e = this;
          return Object(t["a"])(regeneratorRuntime.mark(function n() {
            var o, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.btnLoading = !0, e.formData.data = [], (e.classArr || []).forEach(function (n) {
                    n.fa_icon || (n.fa_icon = "el-icon-menu"), e.formData.data.push(n);
                  }), n.next = 5, Object(r["B"])(e.formData);
                case 5:
                  o = n.sent, i = o.data, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.getData()), e.btnLoading = !1;
                case 9:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        resetForm: function () {
          this.getData();
        },
        rowDrag: function () {
          var e = this,
            n = document.querySelector(".dragBox");
          setTimeout(function () {
            p["a"].create(n, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var n = Object(t["a"])(regeneratorRuntime.mark(function n(o) {
                  var i, c, t, l;
                  return regeneratorRuntime.wrap(function (n) {
                    while (1) switch (n.prev = n.next) {
                      case 0:
                        if (i = e.classArr[o.oldIndex], c = e.classArr[o.newIndex + 1], o.newIndex !== o.oldIndex) {
                          n.next = 4;
                          break;
                        }
                        return n.abrupt("return", !1);
                      case 4:
                        return o.newIndex > o.oldIndex && (c = o.newIndex === e.classArr.length - 1 ? {
                          id: 0
                        } : e.classArr[o.newIndex + 1]), o.newIndex < o.oldIndex && (c = e.classArr[o.newIndex], o.newIndex), n.next = 8, Object(r["q"])({
                          id: i.id,
                          suf_id: c.id
                        });
                      case 8:
                        t = n.sent, l = t.data, 200 !== l.status ? e.$message.error(l.msg) : (e.$message.success(l.msg), e.getData());
                      case 11:
                      case "end":
                        return n.stop();
                    }
                  }, n);
                }));
                function o(e) {
                  return n.apply(this, arguments);
                }
                return o;
              }()
            });
          }, 500);
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {
        this.rowDrag();
      }
    },
    h = m,
    b = (o("076d"), Object(d["a"])(h, i, c, !1, null, "689196c6", null));
  n["default"] = b.exports;
}
</script>

<style scoped data-scope="data-v-e2a0b4ca">
.icon-body {
  padding: 10px;
}
.icon-body .icon-list {
  min-height: 100px;
  overflow-y: scroll;
  font-size: 16px;
}
.icon-body .icon-list div {
  height: 30px;
  line-height: 30px;
  margin-bottom: -5px;
  cursor: pointer;
  width: 33%;
  float: left;
}
.icon-body .icon-list span {
  display: inline-block;
  vertical-align: -.15em;
  fill: currentColor;
  overflow: hidden;
}
</style>

<style scoped data-scope="data-v-689196c6">
.box::v-deep .el-form-item__content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .opt-icon {
  color: #66b1ff;
  font-size: 24px;
  cursor: pointer;
}
.box .opt-icon:hover {
  color: #a6ccf3;
}
</style>
