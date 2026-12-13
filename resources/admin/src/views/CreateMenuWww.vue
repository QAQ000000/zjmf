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
// @include ./CreateMenuWww/website-menu.js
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
