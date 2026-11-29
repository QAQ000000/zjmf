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
        <i class="ml-10 el-icon-edit blue" @click="function () {   return changeName(n, r); }"></i>
        <i class="ml-10 el-icon-remove-outline blue" @click="function () {   return remove(n, r); }"></i>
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
      <el-form-item :label="$lang.page_type" prop="type">
        <el-row>
          <el-col :span="15">
            <el-select style="width: 100%" size="small" :placeholder="$lang.select_page_type" :disabled="editFlag" @change="changeType" v-model="addData.type">
              <el-option v-for="(e, t) in typeOptions" :key="t" :label="e" :value="t"></el-option>
            </el-select>
          </el-col>
          <el-col v-if="2 == addData.type" :span="9">
            <el-checkbox class="ml-10 fr" :true-label="1" :false-label="0" v-model="addData.senior">{{ $lang.senior }}</el-checkbox>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item prop="name">
        <span slot="label">&#32;{{ $lang.name_designation }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.enter_name_designation_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" maxlength="15" :placeholder="$lang.please_enter_name" clearable="" v-model="addData.name"></el-input>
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
              <el-option v-for="(e, t, n) in languageList" :key="n" :label="e" :value="t"></el-option>
            </el-select>
          </el-form-item>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addData.type" label="URL：" prop="url">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" :placeholder="$lang.enter_custom_url" clearable="" v-model="addData.url"></el-input>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addData.type" :label='$lang.tag + "："' prop="tag">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" size="small" :placeholder="$lang.please_enter_tag" clearable="" v-model="addData.tag"></el-input>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="2 == addData.type" prop="pages">
        <span slot="label">&#32;{{ $lang.contains_product }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_contains_product }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-row>
          <el-col :span="15">
            <wlTreeSelect :style='{   width: "100%" }' :defaultExpandAll="false" leaf="" :filterable="true" checkbox="" :props="defaultProps" :data="pageData" nowrap="" @change="changeTest" v-model="addData.pages"></wlTreeSelect>
          </el-col>
        </el-row>
        <p class="input-tip">{{ $lang.product_only_belong_to_one_page }}</p>
      </el-form-item>
      <el-form-item v-if="3 == addData.type" :label="$lang.select_page" prop="pages">
        <el-row>
          <el-col :span="15">
            <wlTreeSelect :style='{   width: "100%" }' :disabled="editFlag" :defaultExpandAll="false" leaf="" :filterable="true" checkbox="" :props="defaultProps" :data="pageData" nowrap="" v-model="addData.pages"></wlTreeSelect>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="0 == addData.type" :label="$lang.select_page" prop="pages">
        <el-row>
          <el-col :span="15">
            <TreeSelect :style='{   width: "100%" }' :defaultExpandAll="false" leaf="" :filterable="true" :props="defaultProps" :data="pageData" nowrap="" v-model="addData.pages"></TreeSelect>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item :label="$lang.icon" prop="icon">
        <el-row>
          <el-col :span="15">
            <el-input style="width: 100%" id="disInput" size="small" :placeholder="$lang.select_icon" clearable="" v-model="addData.icon"></el-input>
          </el-col>
          <el-col :span="1">
            <el-popover placement="bottom-start" width="500" trigger="click">
              <IconSelect ref="iconSelect" @selected="selected($event)"></IconSelect>
              <i :class='addData.icon ? addData.icon + " add-icon-icon" : "el-icon-s-shop add-icon-icon"' slot="reference"></i>
            </el-popover>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addData.senior" :label="$lang.template_page" prop="templatePage">
        <el-row>
          <el-col :span="15">
            <el-select style="width: 100%" size="small" :placeholder="$lang.template_page_tip" v-model="addData.templatePage">
              <el-option v-for="(e, t, n) in templatePageList" :key="n" :label="e" :value="t"></el-option>
            </el-select>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addData.senior" :label="$lang.order_function" prop="orderFuc">
        <el-row>
          <el-col :span="3">
            <el-switch :active-value="1" :inactive-value="0" @change="switchChange" v-model="addData.orderFuc"></el-switch>
          </el-col>
          <el-col v-if="1 == addData.orderFuc" :span="12">
            <el-input style="width: 100%" size="small" :disabled="0 == addData.is_custom" :placeholder="$lang.order_address" clearable="" v-model="addData.orderFucUrl"></el-input>
          </el-col>
          <el-col v-if="1 == addData.orderFuc" :span="2">
            <el-checkbox class="ml-10" :true-label="1" :false-label="0" v-model="addData.is_custom">{{ $lang.custom }}</el-checkbox>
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

<legacy-template index="1">
<div class="icon-body">
  <div class="icon-list">
    <span v-for="(t, n) in iconList" :key="n" class="mr-10 cursor-pointer" @click="selectedIcon(t)">
      <i :class="t"></i>
    </span>
  </div>
</div>
</legacy-template>

<legacy-template index="2">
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
// Baseline module a046 in js/CreateMenu~31ecd969.1b6be465.js:1:3817
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("4de4"), a("c740"), a("4160"), a("caad"), a("d81d"), a("a434"), a("b0c0"), a("a9e3"), a("d3b7"), a("ac1f"), a("25f0"), a("2532"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    i = a("2909"),
    l = a("53ca"),
    o = a("c5a1"),
    d = __adminRender1,
    c = __adminStaticRenderFns1,
    b = {
      name: "IconSelect",
      data: function () {
        return {
          iconList: ["bx bx-search-alt", "bx bx-customize", "bx bx-fullscreen", "bx bx-bell bx-tada", "bx bx-cart", "bx bx-badge-check", "bx bx-user font-size-16 align-middle mr-1", "bx bx-wallet font-size-16 align-middle mr-1", "bx bx-wrench font-size-16 align-middle mr-1", "bx bx-lock-open font-size-16 align-middle mr-1", "bx bx-power-off font-size-16 align-middle mr-1 text-danger", "bx bx-cog bx-spin", "bx bx-home-circle", "bx bx-layout", "bx bx-calendar", "bx bx-chat", "bx bx-file", "bx bx-store", "bx bx-bitcoin", "bx bx-envelope", "bx bx-receipt", "bx bx-briefcase-alt-2", "bx bx-task", "bx bxs-user-detail", "bx bx-detail", "bx bx-user-circle", "bx bx-file", "bx bx-tone", "bx bxs-eraser", "bx bx-list-ul", "bx bxs-bar-chart-alt-2", "bx bx-aperture", "bx bx-map", "bx bx-share-alt", "bx bx-sticker", "bx bx-shield-quarter", "bx bx-upside-down", "bx bx-laugh", "bx bx-meh-blank", "bx bx-happy-beaming", "bx bx-shocked", "bx bx-sleepy", "bx bx-confused", "bx bx-wink-smile", "bx bx-dizzy", "bx bx-happy-heart-eyes", "bx bx-angry", "bx bx-smile", "bx bx-tired", "bx bx-cool", "bx bx-happy-alt", "bx bx-wink-tongue", "bx bx-meh-alt", "bx bx-food-menu", "bx bx-food-tag", "bx bx-female-sign", "bx bx-male-sign", "bx bx-female", "bx bx-male", "bx bx-clinic", "bx bx-health", "bx bx-shekel", "bx bx-yen", "bx bx-won", "bx bx-pound", "bx bx-euro", "bx bx-rupee", "bx bx-ruble", "bx bx-lira", "bx bx-bitcoin", "bx bx-tone", "bx bx-bolt-circle", "bx bx-cake", "bx bx-spa", "bx bx-dish", "bx bx-fridge", "bx bx-image-add", "bx bx-image-alt", "bx bx-space-bar", "bx bx- alarm-add", "bx bx-archive-out", "bx bx-archive-in", "bx bx-add-to-queue", "bx bx-border-radius", "bx bx-check-shield", "bx bx-label", "bx bx-file-find", "bx bx-face", "bx bx-extension", "bx bx-exit", "bx bx-conversation", "bx bx-sort-z-a", "bx bx-sort-a-z", "bx bx-printer", "bx bx-radio", "bx bx-customize", "bx bx-brush-alt", "bx bx-briefcase-alt-2", "bx bx-time-five", "bx bx-pie-chart-alt-2", "bx bx-gas-pump", "bx bx-mobile-vibration", "bx bx-mobile-landscape", "bx bx-border-all", "bx bx-border-bottom", "bx bx-border-top", "bx bx-border-left", "bx bx-border-right", "bx bx-dialpad-alt", "bx bx-filter-alt", "bx bx-brightness", "bx bx-brightness-half", "bx bx-wifi-off", "bx bx-credit-card-alt", "bx bx-band-aid", "bx bx-hive", "bx bx-map-pin", "bx bx-line-chart", "bx bx-receipt", "bx bx-purchase-tag-alt", "bx bx-basket", "bx bx-palette", "bx bx-no-entry", "bx bx-message-alt-dots", "bx bx-message-alt", "bx bx-check-square", "bx bx-log-out-circle", "bx bx-log-in-circle", "bx bx-doughnut-chart", "bx bx-building-house", "bx bx-accessibility", "bx bx-user-voice", "bx bx-cuboid", "bx bx-cube-alt", "bx bx-polygon", "bx bx-square-rounded", "bx bx-square", "bx bx-error-alt", "bx bx-shield-alt-2", "bx bx-paint-roll", "bx bx-droplet", "bx bx-street-view", "bx bx-plus-medical", "bx bx-search-alt-2", "bx bx-bowling-ball", "bx bx-dna", "bx bx-cycling", "bx bx-shape-circle", "bx bx-down-arrow-alt", "bx bx-up-arrow-alt", "bx bx-right-arrow-alt", "bx bx-left-arrow-alt", "bx bx-lock-open-alt", "bx bx-lock-alt", "bx bx-cylinder", "bx bx-pyramid", "bx bx-comment-dots", "bx bx-comment", "bx bx-landscape", "bx bx-book-open", "bx bx-transfer-alt", "bx bx-copy-alt", "bx bx-run", "bx bx-user-pin", "bx bx-grid", "bx bx-code-alt", "bx bx-mail-send", "bx bx-ghost", "bx bx-shape-triangle", "bx bx-shape-square", "bx bx-video-recording", "bx bx-notepad", "bx bx-bug-alt", "bx bx-mouse-alt", "bx bx-edit-alt", "bx bx-chat", "bx bx-book-content", "bx bx-message-square-dots", "bx bx-message-square", "bx bx-slideshow", "bx bx-wallet-alt", "bx bx-memory-card", "bx bx-message-rounded-dots", "bx bx-message-dots", "bx bx-bar-chart-alt-2", "bx bx-store-alt", "bx bx-buildings", "bx bx-home-circle", "bx bx-money", "bx bx-walk", "bx bx-repeat", "bx bx-font-family", "bx bx-joystick-button", "bx bx-paint", "bx bx-unlink", "bx bx-brush", "bx bx-rotate-left", "bx bx-badge-check", "bx bx-caret-right", "bx bx-caret-up", "bx bx-caret-left", "bx bx-calendar-event", "bx bx-magnet", "bx bx-rewind-circle", "bx bx-card", "bx bx-help-circle", "bx bx-test-tube", "bx bx-note", "bx bx-sort-down", "bx bx-sort-up", "bx bx-id-card", "bx bx-badge", "bx bx-grid-small", "bx bx-grid-vertical", "bx bx-grid-horizontal", "bx bx-move-vertical", "bx bx-move-horizontal", "bx bx-stats", "bx bx-equalizer", "bx bx-disc", "bx bx-analyse", "bx bx-search-alt", "bx bx-dollar-circle", "bx bx-football", "bx bx-ball", "bx bx-circle", "bx bx-transfer", "bx bx-fingerprint", "bx bx-font-color", "bx bx-highlight", "bx bx-file-blank", "bx bx-strikethrough", "bx bx-photo-album", "bx bx-code-block", "bx bx-font-size", "bx bx-handicap", "bx bx-dialpad", "bx bx-wind", "bx bx-water", "bx bx-swim", "bx bx-restaurant", "bx bx-box", "bx bx-menu-alt-right", "bx bx-menu-alt-left", "bx bx-video-plus", "bx bx-list-ol", "bx bx-planet", "bx bx-hotel", "bx bx-movie", "bx bx-taxi", "bx bx-train", "bx bx-bath", "bx bx-bed", "bx bx-area", "bx bx-bot", "bx bx-dumbbell", "bx bx-check-double", "bx bx-bus", "bx bx-check-circle", "bx bx-rocket", "bx bx-certification", "bx bx-slider-alt", "bx bx-sad", "bx bx-meh", "bx bx-happy", "bx bx-cart-alt", "bx bx-car", "bx bx-loader-alt", "bx bx-loader-circle", "bx bx-wrench", "bx bx-alarm-off", "bx bx-layout", "bx bx-dock-left", "bx bx-dock-top", "bx bx-dock-right", "bx bx-dock-bottom", "bx bx-dock-bottom", "bx bx-world", "bx bx-selection", "bx bx-paper-plane", "bx bx-slider", "bx bx-loader", "bx bx-chalkboard", "bx bx-trash-alt", "bx bx-grid-alt", "bx bx-command", "bx bx-window-close", "bx bx-notification-off", "bx bx-plug", "bx bx-infinite", "bx bx-carousel", "bx bx-hourglass", "bx bx-briefcase-alt", "bx bx-wallet", "bx bx-station", "bx bx-collection", "bx bx-tv", "bx bx-closet", "bx bx-paperclip", "bx bx-expand", "bx bx-pen", "bx bx-purchase-tag", "bx bx-images", "bx bx-pie-chart-alt", "bx bx-news", "bx bx-downvote", "bx bx-upvote", "bx bx-globe-alt", "bx bx-store", "bx bx-hdd", "bx bx-skip-previous-circle", "bx bx-skip-next-circle", "bx bx-chip", "bx bx-cast", "bx bx-body", "bx bx-phone-outgoing", "bx bx-phone-incoming", "bx bx-collapse", "bx bx-rename", "bx bx-rotate-right", "bx bx-horizontal-center", "bx bx-ruler", "bx bx-import", "bx bx-calendar-alt", "bx bx-battery", "bx bx-server", "bx bx-task", "bx bx-folder-open", "bx bx-film", "bx bx-aperture", "bx bx-phone-call", "bx bx-up-arrow", "bx bx-undo", "bx bx-timer", "bx bx-support", "bx bx-subdirectory-right", "bx bx-right-arrow", "bx bx-", "bx bx-revision", "bx bx-repost", "bx bx-reply", "bx bx-reply-all", "bx bx-redo", "bx bx-radar", "bx bx-poll", "bx bx-list-check", "bx bx-like", "bx bx-left-arrow", "bx bx-joystick-alt", "bx bx-history", "bx bx-flag", "bx bx-first-aid", "bx bx-export", "bx bx-down-arrow", "bx bx-dislike", "bx bx-crown", "bx bx-barcode", "bx bx-user"]
        };
      },
      methods: {
        selectedIcon: function (e) {
          this.$emit("selected", e), document.body.click();
        }
      },
      created: function () {}
    },
    u = b,
    x = (a("7db8"), a("2877")),
    p = Object(x["a"])(u, d, c, !1, null, "038d353f", null),
    f = p.exports,
    g = __adminRender2,
    m = __adminStaticRenderFns2,
    h = (a("c975"), a("5530")),
    v = a("b452"),
    y = {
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
          this.checkbox || this.leaf && !t.isLeaf || 1 != e.is_display && (this.selecteds = [e], this.options_show = !1, this.$emit("change", this.selecteds));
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
            var a = v["DataType"].isObject(e[0]) ? e.map(function (e) {
              return e[t.nodeKey];
            }) : e;
            return this.$set(this, "checked_keys", a), void this.$nextTick(function () {
              t.selecteds = t.$refs["tree-select"].getCheckedNodes(t.leaf);
            });
          }
          var n = Array.isArray(e) ? e[0] : e;
          v["DataType"].isObject(n) ? (this.selecteds = [n], this.$nextTick(function () {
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
          return Object(h["a"])({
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
    _ = y,
    D = (a("a17f"), Object(x["a"])(_, g, m, !1, null, null, null)),
    k = D.exports,
    w = a("019f3"),
    $ = {
      components: {
        IconSelect: f,
        TreeSelect: k
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          zjmf_cw_license_type: sessionStorage.getItem("zjmf_cw_license_type"),
          templatePageList: {},
          confirmLoading: !1,
          muti: 0,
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
          menuType: "",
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
          addData: {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          },
          pageData: [],
          typeOptions: [],
          treeData: [],
          addRules: {
            type: [{
              required: !0,
              message: this.$lang.select_page_type,
              trigger: "change"
            }],
            pages: [{
              required: !0,
              message: this.$lang.please_select_page,
              trigger: "change"
            }],
            product: [{
              required: !0,
              message: this.$lang.select_product,
              trigger: "change"
            }],
            url: [{
              required: !0,
              message: this.$lang.enter_url,
              trigger: "blur"
            }],
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {
        this.getLanguage();
      },
      mounted: function () {
        this.getData(), this.getType();
      },
      watch: {
        "addData.type": function (e) {
          2 == e ? (this.addRules.pages[0].message = "", this.addRules.pages[0].required = !1) : (this.addRules.pages[0].required = !0, this.addRules.pages[0].message = this.$lang.please_select_page);
        }
      },
      methods: {
        changeTest: function () {
          var e = [];
          e = "object" == Object(l["a"])(this.addData.pages[0]) ? this.addData.pages.map(function (e) {
            return e.id;
          }) : this.addData.pages, this.getSeniorConfig(e);
        },
        getSeniorConfig: function (e) {
          var t = this;
          Object(o["i"])({
            pIds: e
          }).then(function (e) {
            200 == e.data.status && (t.addData.templatePage = e.data.data.templatePage, t.addData.orderFucUrl = e.data.data.orderFucUrl);
          });
        },
        switchChange: function () {
          0 == this.zjmf_cw_license_type && (this.$message.error("此功能仅专业版可用"), this.addData.orderFuc = 0);
        },
        dialogClose: function () {
          this.$refs.addForm.resetFields();
        },
        deleteLang: function (e) {
          this.addedLangList = this.addedLangList.filter(function (t) {
            return t.key !== e.key;
          }), this.languageList[e.key] = e.label, this.$forceUpdate();
        },
        changeLang: function () {
          for (var e in this.languageList) if (e === this.language) {
            var t = {
              key: e,
              label: this.languageList[e],
              value: ""
            };
            this.addedLangList.push(t), delete this.languageList[e], this.language = "", this.$forceUpdate();
          }
          this.showLang = !1;
        },
        addLang: function () {
          this.showLang = !this.showLang;
        },
        getLanguage: function (e) {
          var t = this;
          Object(o["j"])().then(function (a) {
            if (200 === !a.data.status) t.$message.error(a.data.msg);else if (t.languageList = a.data.data, t.languageListClone = Object(w["a"])(a.data.data), e) for (var n in e.lang) delete t.languageList[n], t.$forceUpdate();
          });
        },
        changeName: function (e, t) {
          var a = this;
          if (t.is_display) this.$message.warning(this.$lang.feature_is_disabled);else {
            for (var n in this.getLanguage(t), this.editFlag = !0, this.editId = t.id, this.addData.muti = t.muti, this.addedLangList = [], this.dialogVisible = !0, this.addData.type = parseInt(t.nav_type), this.addData.name = t.name, this.addData.icon = t.fa_icon, this.addData.url = t.url, this.addData.tag = t.tag, this.addData.templatePage = t.templatePage, this.addData.senior = Number(t.senior), this.addData.is_custom = t.is_custom ? Number(t.is_custom) : 0, this.$nextTick(function () {
              a.addData.orderFuc = Number(t.orderFuc);
            }), this.addData.orderFucUrl = t.orderFucUrl, this.showLang = !1, t.lang) {
              var r = {
                key: n,
                label: this.trasnLang(n),
                value: t.lang[n]
              };
              this.addedLangList.push(r);
            }
            if (0 === parseInt(t.nav_type) || 3 === parseInt(t.nav_type)) {
              var s = {
                menu_type: this.menuType,
                nav_type: parseInt(t.nav_type)
              };
              Object(o["q"])(s).then(function (e) {
                200 !== e.data.status ? a.$message.error(e.data.msg) : (a.pageData = e.data.data, a.addData.pages = [t.id]);
              });
            }
            if (2 === parseInt(t.nav_type)) {
              var i = t.relid.split(",").map(function (e) {
                  return parseInt(e);
                }),
                l = this.ids.filter(function (e) {
                  return !i.includes(e);
                });
              Object(o["p"])({
                ids: l,
                id: t.id,
                m_id: this.menuId
              }).then(function (e) {
                200 !== e.data.status ? a.$message.error(e.data.msg) : (a.pageData = e.data.data.list, a.addData.pages = t.relid.split(","), a.templatePageList = e.data.data.tplList);
              });
            }
            setTimeout(function () {
              document.getElementById("disInput").disabled = !0;
            }, 50);
          }
        },
        trasnLang: function (e) {
          for (var t in this.languageListClone) if (t == e) return this.languageListClone[t];
        },
        mapTree: function (e) {
          var t = this;
          e.forEach(function (e) {
            if (e.id !== t.editId) e.son && e.son.length > 0 && t.mapTree(e.son);else {
              var a = {};
              switch (t.addData.type) {
                case 0:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                case 1:
                  e.url = t.addData.url, e.tag = t.addData.tag, e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                case 2:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.relid = t.addData.pages.map(function (e) {
                    return e.id || e;
                  }).toString(), e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a, e.senior = t.addData.senior, e.is_custom = t.addData.is_custom, e.templatePage = t.addData.templatePage, e.orderFuc = t.addData.orderFuc, e.orderFucUrl = t.addData.orderFucUrl;
                  break;
                case 3:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                default:
                  break;
              }
            }
          });
        },
        addConfirm: function () {
          var e = this;
          this.$refs.addForm.validate(function (t) {
            if (t) {
              var a = {};
              if (e.addedLangList.forEach(function (e) {
                a[e.key] = e.value;
              }), e.editFlag) e.mapTree(e.treeData), e.saveChange();else if (0 === e.addData.type) {
                var n = {
                  fa_icon: e.addData.icon,
                  id: e.addData.pages[0].id,
                  pid: e.menuId,
                  name: e.addData.name,
                  nav_type: e.addData.type,
                  nav_type_name: e.typeOptions[e.addData.type],
                  order: "0",
                  lang: a,
                  muti: e.addData.muti
                };
                e.treeData.push(n), e.dialogVisible = !1, e.addData = {
                  type: "",
                  url: "",
                  tag: "",
                  pages: [],
                  name: "",
                  icon: "",
                  muti: 0,
                  senior: 0,
                  templatePage: "",
                  orderFuc: 1,
                  orderFucUrl: "",
                  is_custom: 0
                };
              } else if (1 === e.addData.type) {
                var r = {
                  url: e.addData.url,
                  tag: e.addData.tag,
                  name: e.addData.name,
                  menu_id: e.menuId
                };
                e.confirmLoading = !0, Object(o["a"])(r).then(function (t) {
                  if (200 !== t.data.status) e.$message.error(t.data.msg);else {
                    var n = {
                      fa_icon: e.addData.icon,
                      id: t.data.data,
                      pid: e.menuId,
                      name: e.addData.name,
                      nav_type: e.addData.type,
                      nav_type_name: e.typeOptions[e.addData.type],
                      order: "0",
                      lang: a,
                      url: e.addData.url,
                      tag: e.addData.tag,
                      muti: e.addData.muti
                    };
                    e.treeData.push(n), e.dialogVisible = !1, e.addData = {
                      type: "",
                      url: "",
                      tag: "",
                      pages: [],
                      name: "",
                      icon: "",
                      muti: 0,
                      senior: 0,
                      templatePage: "",
                      orderFuc: 1,
                      orderFucUrl: "",
                      is_custom: 0
                    }, e.confirmLoading = !1;
                  }
                });
              } else if (2 === e.addData.type) {
                var s = {
                  name: e.addData.name,
                  menu_id: e.menuId
                };
                e.confirmLoading = !0, Object(o["c"])(s).then(function (t) {
                  if (200 !== t.data.status) e.$message.error(t.data.msg);else {
                    var n,
                      r = {
                        fa_icon: e.addData.icon,
                        pid: e.menuId,
                        name: e.addData.name,
                        nav_type: e.addData.type,
                        nav_type_name: e.typeOptions[e.addData.type],
                        order: "0",
                        id: t.data.data,
                        relid: e.addData.pages.map(function (e) {
                          return e.id;
                        }).toString(),
                        lang: a,
                        muti: e.addData.muti,
                        senior: e.addData.senior,
                        is_custom: e.addData.is_custom,
                        templatePage: e.addData.templatePage,
                        orderFuc: e.addData.orderFuc,
                        orderFucUrl: e.addData.orderFucUrl
                      };
                    e.treeData.push(r);
                    var s = e.addData.pages.map(function (e) {
                      return e.id;
                    });
                    (n = e.ids).push.apply(n, Object(i["a"])(s)), e.dialogVisible = !1, e.addData = {
                      type: "",
                      url: "",
                      tag: "",
                      pages: [],
                      name: "",
                      icon: "",
                      muti: 0,
                      senior: 0,
                      templatePage: "",
                      orderFuc: 1,
                      orderFucUrl: "",
                      is_custom: 0
                    }, e.confirmLoading = !1;
                  }
                });
              } else e.addData.pages.forEach(function (t) {
                var n = {
                  fa_icon: e.addData.icon,
                  pid: e.menuId,
                  name: e.addData.name,
                  nav_type: e.addData.type,
                  nav_type_name: e.typeOptions[e.addData.type],
                  order: "0",
                  id: t.id,
                  lang: a,
                  muti: e.addData.muti
                };
                e.treeData.push(n), e.dialogVisible = !1;
              });
            }
          });
        },
        selected: function (e) {
          this.addData.icon = e;
        },
        changeType: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, i, l, d;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (t.addData.url = "", t.addData.tag = "", t.addData.pages = [], t.addData.name = "", t.addData.icon = "", t.addData.muti = 0, t.addData.senior = 0, t.addData.is_custom = 0, t.addData.templatePage = "", t.addData.order = 1, t.addData.orderUrl = "", t.addedLangList = [], t.pageData = [], t.showLang = !1, 0 !== e && 3 !== e) {
                    a.next = 21;
                    break;
                  }
                  return n = {
                    menu_type: t.menuType,
                    nav_type: e
                  }, a.next = 18, Object(o["q"])(n);
                case 18:
                  r = a.sent, s = r.data, 200 !== s.status ? t.$message.error(s.msg) : t.pageData = s.data;
                case 21:
                  if (2 !== e) {
                    a.next = 28;
                    break;
                  }
                  return i = t.ids.toString(), a.next = 25, Object(o["p"])({
                    ids: i,
                    m_id: t.menuId
                  });
                case 25:
                  l = a.sent, d = l.data, 200 !== d.status ? t.$message.error(d.msg) : (t.pageData = d.data.list, t.templatePageList = d.data.tplList);
                case 28:
                  t.$refs.addForm.clearValidate();
                case 29:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getType: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["n"])();
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : e.typeOptions = n.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        cancelChange: function () {
          sessionStorage.getItem("formData") && (this.formData = JSON.parse(sessionStorage.getItem("formData"))), sessionStorage.getItem("treeData") && (this.treeData = JSON.parse(sessionStorage.getItem("treeData")));
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["k"])({
                    menu_id: e.menuId
                  });
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.formData.name = n.data.name, e.formData.type = n.data.cn_name, e.menuType = n.data.type, e.treeData = n.data.nav_list || [], sessionStorage.setItem("formData", JSON.stringify(e.formData)), sessionStorage.setItem("treeData", JSON.stringify(e.treeData)), e.dialogVisible = !1, n.data.nav_list.length || (e.emptyText = e.$lang.no_data));
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleChanged: function (e) {},
        cancel: function () {
          this.dialogVisible = !1, this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          };
        },
        handleClose: function (e) {
          this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          }, e();
        },
        addMenu: function () {
          this.getLanguage(), this.muti = 0, this.addedLangList = [], this.editFlag = !1, this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          }, this.dialogVisible = !0;
        },
        saveChange: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.treeData.forEach(function (e) {
                    e.pid = "0";
                  }), a = {
                    del_ids: e.del_ids,
                    menu_id: e.menuId,
                    menu_name: e.formData.name,
                    nav_list: e.treeData
                  }, e.confirmLoading = !0, e.btnLoading = !0, t.next = 6, Object(o["r"])(a);
                case 6:
                  n = t.sent, r = n.data, 200 !== r.status ? (e.$message.error(r.msg), e.confirmLoading = !1, e.btnLoading = !1) : (e.$message.success(r.msg), e.confirmLoading = !1, e.btnLoading = !1, e.getData());
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleDragStart: function (e, t) {},
        handleDragEnter: function (e, t, a) {},
        handleDragLeave: function (e, t, a) {},
        handleDragOver: function (e, t, a) {},
        handleDragEnd: function (e, t, a, n) {},
        handleDrop: function (e, t, a, n) {},
        remove: function (e, t) {
          var a = e.parent,
            n = a.data.son || a.data,
            r = n.findIndex(function (e) {
              return e.id === t.id;
            });
          n.splice(r, 1), this.deepMapTree(t), this.$message.success(this.$lang.successfully_delete);
        },
        deepMapTree: function (e) {
          var t = this,
            a = [];
          Array.isArray(e) ? a = e : a.push(e), a.forEach(function (e) {
            t.del_ids.push(e.id), e.son && e.son.length > 0 && t.deepMapTree(e.son);
          });
        },
        allowDrop: function (e, t, a) {
          return !0;
        },
        allowDrag: function (e) {
          return !0;
        }
      }
    },
    C = $,
    L = (a("2133"), Object(x["a"])(C, n, r, !1, null, "04835ffa", null));
  t["default"] = L.exports;
}
</script>

<style scoped data-scope="data-v-038d353f">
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

<style>
.wl-tree-select {
  position: relative;
  display: inline-block;
  width: 240px;
  vertical-align: middle;
  outline: none;
}
.wl-tree-select .selected-box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  border: 1px solid #dcdfe6;
  padding: 0 5px 0 8px;
  width: 100%;
  min-height: 36px;
  line-height: 32px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  border-radius: 4px;
  cursor: pointer;
  outline: none;
}
.wl-tree-select .selected-box:focus {
  border-color: #409eff;
}
.wl-tree-select .selected-box>.tag-box {
  display: inline-block;
  width: calc(100% - 20px);
  text-align: left;
}
.wl-tree-select .selected-box>.icon-box {
  float: right;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  width: 20px;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: Center;
  -ms-flex-align: Center;
  align-items: Center;
  color: #c0c4cc;
}
.wl-tree-select .selected-box.size-small {
  min-height: 32px;
  line-height: 28px;
}
.wl-tree-select .selected-box.size-mini {
  min-height: 28px;
  line-height: 24px;
}
.wl-tree-select .selected-box.size-default {
  min-height: 40px;
  line-height: 36px;
}
.wl-tree-select .no-wrap {
  height: 36px;
}
.wl-tree-select .no-wrap>.tag-box {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.wl-tree-select .wl-disabled {
  background: #eee;
  cursor: no-drop;
}
.wl-tree-select .wl-disabled:focus {
  border-color: #dcdfe6;
}
.wl-tree-select .wl-disabled .el-tag__close {
  cursor: no-drop;
}
.wl-tree-select .wl-select-tag {
  max-width: 100%;
  text-overflow: ellipsis;
  overflow: hidden;
  word-wrap: break-word;
  word-break: break-all;
  vertical-align: middle;
}
.wl-tree-select .wl-select-tag+.wl-select-tag {
  margin-left: 4px;
}
.wl-treeselect-popover {
  height: 360px;
}
.wl-treeselect-popover>.el-scrollbar__wrap {
  overflow-x: hidden;
}
.wl-options-tree {
  display: inline-block !important;
  min-width: 100%;
}
.wl-options-tree .el-tree-node__content {
  height: 34px;
  line-height: 34px;
}
.wl-placeholder-box {
  color: #c0c4cc;
  margin: 0;
}
.fade-in-enter-active,.fade-in-leave-active {
  -webkit-transition: all .4s;
  transition: all .4s;
}
.fade-in-enter,.fade-in-leave-to {
  opacity: 0;
  -webkit-transform: translateY(-10px);
  transform: translateY(-10px);
}
.fade-rotate-enter-active,.fade-rotate-leave-active {
  -webkit-transition: all .2s;
  transition: all .2s;
}
.fade-rotate-enter,.fade-rotate-leave-to {
  -webkit-transform: rotate(45deg);
  transform: rotate(45deg);
}
</style>

<style scoped data-scope="data-v-04835ffa">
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
  width: 70px;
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
