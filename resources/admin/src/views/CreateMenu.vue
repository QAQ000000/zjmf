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
        // @include ./CreateMenu/menu-editor.js
      }
    },
    C = $,
    L = (a("2133"), Object(x["a"])(C, n, r, !1, null, "04835ffa", null));
  t["default"] = L.exports;
}
</script>

<style scoped data-scope="data-v-038d353f" src="./CreateMenu/icon-picker.css"></style>

<style src="./CreateMenu/tree-select.css"></style>

<style scoped data-scope="data-v-04835ffa" src="./CreateMenu/menu-editor.css"></style>
