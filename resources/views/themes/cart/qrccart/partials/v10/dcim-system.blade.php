<!-- 镜像 -->
<el-form-item :label="lang.common_cloud_text5" class="image" id="image">
  <div class="image-box">
    <div class="image-ul">
      <div class="image-item" v-for="(item,index) in calcImageList" :key="item.id"
        :class="{hover: curImage===index, active: imageName === item.name}" @click="changeImage(item,index)"
        @mouseenter="mouseenter(index)" @mouseleave="hover = false">
        <img :src="`@themeAsset('v10/img/')${item.icon}.svg`" alt="" class="icon" />
        <div class="r-info">
          <p class="name">@{{item.name}}</p>
          <p class="version">@{{curImageId === item.id ? version:
            lang.choose_version}}
          </p>
        </div>
        <div class="version-select" v-show="(curImage === index) && hover">
          <div class="v-item" :class="{active: ver.id === params.image_id}" v-for="(ver,v) in item.image"
            :key="ver.id" @click="chooseVersion(ver,item.id)">
            <el-popover placement="right" trigger="hover" :disabled="ver.name.length < 20" popper-class="image-pup"
              :content="ver.name">
              <span slot="reference">@{{ver.name}}</span>
            </el-popover>
          </div>
        </div>
      </div>
      <div class="empty-image" :class="{isHide: !isHide}" @click="isHide = !isHide" v-show="filterIamge.length > 5">
        <i class="el-icon-arrow-down"></i>
      </div>
    </div>
  </div>
  <p class="s-tip" v-if="imageName">@{{imageName && (imageName.indexOf('Win') !== -1 ? lang.mf_tip26 :
    lang.mf_tip27)}}
  </p>
  <span class="error-tip" v-show="showImage">@{{lang.mf_tip6}}</span>
</el-form-item>
<!-- 其他配置 -->
<template v-if="isLogin">
  <p class="com-tit">@{{lang.other_config}}</p>
  <el-form-item :label="lang.login_way">
    <el-radio-group v-model="login_way">
      <el-radio-button :label="lang.auto_create"></el-radio-button>
    </el-radio-group>
    <p class="s-tip" v-if="login_way === lang.auto_create">@{{lang.mf_tip5}}</p>
  </el-form-item>
  <el-form-item class="optional">
    <template slot="label">
      @{{lang.cloud_name}}
      <el-tooltip class="item" effect="light" :content="lang.mf_tip14" placement="top">
        <i class="el-icon-warning-outline"></i>
      </el-tooltip>
    </template>
    <el-input v-model="params.notes" :placeholder="lang.mf_tip15"></el-input>
  </el-form-item>
</template>
