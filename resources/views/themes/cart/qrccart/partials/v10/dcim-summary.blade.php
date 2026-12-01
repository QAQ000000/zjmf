<!-- 底部 -->
<div class="f-order">
  <div class="l-empty"></div>
  <div class="el-main">
    <div class="main-card">
      <div class="left">
        <div class="time">
          <span class="l-txt">@{{lang.mf_time}}</span>
          <el-select v-model="params.duration_id" class="duration-select" popper-class="duration-pup"
            :visible-arrow="false" :placeholder="`${lang.placeholder_pre2}${lang.mf_duration}`"
            @change="changeDuration">
            <el-option v-for="item in cycleList" :key="item.id" :label="item.name" :value="item.id">
              <span class="txt">@{{item.name}}</span>
              <span class="tip" v-if="item.discount">@{{item.discount}}@{{lang.mf_tip25}}</span>
            </el-option>
          </el-select>
        </div>
        <!-- <div class="num">
          <span class="l-txt">@{{lang.shoppingCar_goodsNums}}</span>
          <el-input-number v-model="qty" :min="1" :max="999" @change="changQty"></el-input-number>
        </div> -->
      </div>
      <div class="mid">
        <el-popover placement="top" trigger="hover" popper-class="cur-content">
          <div class="content">
            <div class="tit">@{{lang.mf_tip7}}</div>
            <div class="con">
              <p class="c-item">
                <span class="l-txt">@{{lang.cloud_table_head_1}}：</span>
                @{{calcArea}}
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.usable_area}}：</span>
                @{{calcUsable}}
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.mf_specs}}：</span>
                @{{calcSpecs}}
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.common_cloud_title3}}：</span>
                @{{calcIpUnit(this.params.ip_num)}}
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.ip_line}}：</span>
                @{{calcLine}}
              </p>
              <p class="c-item" v-if="lineType === 'bw'">
                <span class="l-txt">@{{lang.mf_bw}}：</span>
                @{{params.bw === 'NC' ? lang.actual_bw : (params.bw && params.bw !== 'NC' ? params.bw + 'Mbps':
                '--')}}
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.cloud_menu_5}}：</span>
                @{{version || '--'}}
              </p>
              <p class="c-item" v-if="lineType === 'flow'">
                <span class="l-txt">@{{lang.mf_flow}}：</span>
                @{{params.flow ? params.flow + 'GB': (params.flow === 0 ? lang.mf_tip28:'--')}}
              </p>
              <p class="c-item" v-if="lineDetail.defence && params.peak_defence">
                <span class="l-txt">@{{lang.peak_defence}}：</span>
                @{{ params.peak_defence * 1 ? (params.peak_defence + 'G') : lang.no_defense}}
              </p>
            </div>
          </div>
          <a class="link" slot="reference">@{{lang.cur_config}}</a>
        </el-popover>
        <div class="line-empty"></div>
        <el-popover placement="top" trigger="hover" popper-class="free-content">
          <div class="content">
            <div class="tit">@{{lang.config_free_details}}</div>
            <div class="con">
              <p class="c-item" v-for="(item,index) in preview" :key="index">
                <span class="l-txt">@{{item.name}}：@{{item.value}}</span>
                <span class="price">@{{commonData.prefix}}@{{item.price}}</span>
              </p>
            </div>
            <div class="bot">
              <p class="c-item" v-if="discount || levelNum">
                <span class="l-txt">@{{lang.mf_discount}}：</span>
                <span class="price">-@{{commonData.prefix}}@{{(discount * 1 + levelNum * 1 >= totalPrice * 1 *
                  qty ? totalPrice * 1 * qty : discount * 1 + levelNum * 1).toFixed(2)}}</span>
              </p>
              <p class="c-item">
                <span class="l-txt">@{{lang.mf_total}}：</span>
                <span class="price">@{{commonData.prefix}}@{{calcTotalPrice}}</span>
              </p>
            </div>
          </div>
          <a class="link" slot="reference">@{{lang.config_free}}</a>
        </el-popover>
        <div class="bot-price" v-loading="loadingPrice">
          <div class="new">@{{commonData.prefix}}<span>@{{calcTotalPrice}}</span>
            <el-popover placement="top" width="200" trigger="hover" v-if="levelNum || discount"
              popper-class="level-pup">
              <div class="show-config-list">
                <p v-if="levelNum">@{{lang.shoppingCar_tip_text2}}：@{{commonData.prefix}} @{{ levelNum |
                  filterMoney }}</p>
                <p v-if="discount">@{{lang.shoppingCar_tip_text4}}：@{{commonData.prefix}} @{{ discount |
                  filterMoney }}</p>
              </div>
              <i class="el-icon-warning-outline total-icon" slot="reference"></i>
            </el-popover>
          </div>
          <div class="old">
            <div class="show" v-if="discount || levelNum ">
              @{{commonData.prefix}}@{{(totalPrice * 1 * qty).toFixed(2)}}
            </div>
            <!-- 优惠码 -->
            <!-- 未使用 -->
            <el-popover placement="top" trigger="click" popper-class="discount-pup" v-model="dis_visible"
              v-if="!discount">
              <div class="discount">
                <img src="@themeAsset('v10/img/close_icon.png')" alt=""
                  class="close" @click="dis_visible = !dis_visible">
                <div class="code">
                  <el-input v-model="promo.promo_code"
                    :placeholder="`${lang.placeholder_pre1}${lang.cloud_code}`"></el-input>
                  <button class="sure" @click="useDiscount">@{{lang.referral_btn6}}</button>
                </div>
                <span class="error-tip" v-show="showErr">@{{lang.mf_tip8}}</span>
              </div>
              <p class="use" slot="reference" v-show="hasDiscount">@{{lang.use_discount}}</p>
            </el-popover>
            <!-- 已使用 -->
            <div class="used" v-else>
              <span>@{{promo.promo_code}}</span>
              <i class="el-icon-circle-close" @click="canclePromo"></i>
            </div>
          </div>
        </div>
      </div>
      <div class="right">
        <div class="buy" @click="handlerCart">@{{calcCartName}}</div>
      </div>
    </div>
  </div>

</div>
