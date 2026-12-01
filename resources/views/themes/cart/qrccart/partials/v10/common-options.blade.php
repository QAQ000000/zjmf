<div class="l-config">
  <div class="description" v-html="calStr" v-if="calStr"></div>
  <!-- 自定义配置项 -->
  <div class="config-item" v-for="item in configoptions" :key="item.id">
    <p class="config-tit">@{{item.option_name}}</p>
    <template v-if="item.option_type === 'os'">
      <!-- 镜像组选择框 -->
      <el-select class="os-select os-group-select" v-model="osGroupId"
        @change="(e)=>osSelectGroupChange(e,item)">
        <img class="os-group-img" :src="osIcon" slot="prefix" alt="">
        <el-option v-for="items in item.subs" :key='items.os' :value="items.os" :label="items.os">
          <div class="option-label">
            <img class="option-img"
              :src="'@themeAsset('v10/img/')' + items.os + '.svg'"
              alt="">
            <span class="option-text">@{{items.os}}</span>
          </div>
        </el-option>
      </el-select>
      <!-- 镜像实际选择框 -->
      <el-select class="os-select" v-model="configForm[item.id]" @change="osSelectChange">
        <el-option v-for="os in osSelectData" :key="os.id" :value="os.id" :label="os.option_name"></el-option>
      </el-select>
    </template>
    <!-- 配置项 -->
    <div class="config-way">
      <!-- 下拉单选/多选 -->
      <el-select v-model="configForm[item.id]" :placeholder="lang.com_config.please_select"
        v-if="item.option_type === 'select' || item.option_type ==='multi_select'"
        :multiple="item.option_type ==='multi_select'" collapse-tags @change="changeItem(item)">
        <el-option v-for="item in item.subs" :key="item.id" :label="item.option_name" :value="item.id">
        </el-option>
      </el-select>
      <!-- 是否 -->
      <el-switch v-model="configForm[item.id]" v-if="item.option_type ==='yes_no'" active-color="#0052D9"
        :active-value="calcSwitch(item,true)" :inactive-value="calcSwitch(item,false)"
        @change="changeConfig(false)">
      </el-switch>
      <!-- 数据输入 -->
      <el-input-number v-model="configForm[item.id]" :min="item.qty_min" :max="item.qty_max"
        v-if="item.option_type ==='quantity'" @change="changeConfig(false)">
      </el-input-number>
      <!-- 数量拖动 -->
      <div class="slider" v-if="item.option_type ==='quantity_range'">
        <span class="min">@{{item.qty_min}}</span>
        <el-slider v-model="configForm[item.id][0]" @change="changeConfig(false)" :min="item.qty_min"
          :max="item.qty_max">
        </el-slider>
        <span class="max">@{{item.qty_max}}</span>
        <el-input-number v-model="configForm[item.id][0]" :controls="false" :min="item.qty_min"
          :max="item.qty_max" @change="changeNum($event, item.id)"></el-input-number>
      </div>

      <!-- 点击单选 -->
      <div class="click-select" v-if="item.option_type ==='radio'">
        <div class="item" v-for="el in item.subs" :key="el.id"
          :class="{'com-active': el.id === configForm[item.id]}" @click="changeClick(item.id, el)">
          @{{el.option_name}}
          <i class="el-icon-check"></i>
        </div>
      </div>

      <!-- 区域选择 -->

      <div class="area-box" v-if="item.option_type ==='area'">
        <p class="tit">@{{lang.account_label4}}</p>
        <div class="country">
          <div class="item" v-for="(el,index) in filterCountry[item.id]" :key="index"
            :class="{'com-active': index  === curCountry[item.id] }" @click="changeCountry(item.id,index)">
            <img :src="`/upload/common/country/${el[0].country}.png`" alt="">
            <span>@{{calcCountry(el[0].country)}}</span>
            <i class="el-icon-check"></i>
          </div>
        </div>
        <p class="tit">@{{lang.city}}</p>
        <div class="city">
          <div class="item" v-for="el in filterCountry[item.id][curCountry[item.id]]"
            :class="{'com-active': el.id  === configForm[item.id] }" @click="changeCity(el, item.id)">
            <img :src="`/upload/common/country/${el.country}.png`" alt="">
            <span>@{{el.option_name}}</span>
            <i class="el-icon-check"></i>
          </div>
        </div>
      </div>

      <!-- 后缀单位 -->
      <span class="unit">@{{item.unit}}</span>
    </div>
    <!-- 描述 -->
    <p class="des" v-if="item.option_type !== 'area' && item.description" v-html="calcDes(item.description)">
    </p>
  </div>
  <!-- 周期 -->
  <div class="config-item">
    <p class="config-tit">@{{lang.cycle}}</p>
    <div class="onetime cycle" v-if="basicInfo.pay_type === 'onetime'">
      <!-- <p>@{{lang.product_onetime_free}}：@{{commonData.prefix}}@{{onetime}}</p> -->
      <div class="item com-active">
        <p class="name">@{{lang.common_cloud_text6}}</p>
        <!-- <p class="price">@{{commonData.prefix}}@{{onetime}}</p> -->
        <i class="el-icon-check"></i>
      </div>
    </div>
    <div class="onetime cycle" v-if="basicInfo.pay_type === 'free'">
      <!-- <p>@{{lang.product_free}}</p> -->
      <div class="item com-active">
        <p class="name">@{{lang.product_free}}</p>
        <!-- <p class="price">@{{commonData.prefix}}0.00</p> -->
        <i class="el-icon-check"></i>
      </div>
    </div>
    <div class="cycle"
      v-if="basicInfo.pay_type === 'recurring_prepayment' || basicInfo.pay_type === 'recurring_postpaid'">
      <div class="item" v-for="(item,index) in custom_cycles" :key="item.id" @click="changeCycle(item,index)"
        :class="{'com-active': index === curCycle }">
        <p class="name" style="margin-bottom: 0;">@{{item.name}}</p>

        <!-- <p class="price">@{{commonData.prefix}}@{{((item.cycle_amount !== '' ? item.cycle_amount :
          item.amount) * 1).toFixed(2) | filterMoney}}</p> -->
        <i class="el-icon-check"></i>
      </div>
    </div>
  </div>

  <div class="config-item" v-show="is_show_custom">
    <p class="config-tit">@{{lang.other_config}}</p>
    <custom-goods :id="id" :self_defined_field.sync="self_defined_field" :is_show_custom.sync="is_show_custom"
      class="custom-config" ref="customGoodRef">
    </custom-goods>
  </div>

</div>
