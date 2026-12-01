<!-- 配置预览 -->
<div class="order-right" :class="{'is-scroll': isScroll}">
  <div class="right-main">
    <div class="right-title">
      @{{lang.product_preview}}
    </div>
    <div class="info">
      <p class="des">
        <span>@{{basicInfo.name}}</span>
        <!-- <span v-if="base_price*1">@{{commonData.prefix}}@{{ Number(base_price).toFixed(2) |
        filterMoney}}</span> -->
      </p>
      <p class="des" v-for="(item,index) in showInfo" :key="index">
        <span class="name">@{{item.name}}</span>
        <span class="value">@{{item.value}}</span>
        <span class="price">@{{commonData.prefix}}@{{item.price | filterMoney}}</span>
      </p>
    </div>
    <div class="subtotal">
      <span class="name">@{{lang.shoppingCar_goodsTotalPrice}}：</span>
      <span v-loading="dataLoading">@{{commonData.prefix }}@{{((onePrice * 1).toFixed(2)) | filterMoney
        }}</span>
    </div>
  </div>

  <div class="f-box" v-if="isShowBtn">
    <!-- 合计 优惠码 购买按钮 -->
    <div class="order-right-footer">
      <div class="order-right-item" v-if="basicInfo.allow_qty">
        <div class="row">
          <div class="label">@{{lang.shoppingCar_goodsNums}}</div>
          <div class="value del-add">
            <span class="del" @click="delQty" :class="{disabled: basicInfo.allow_qty === 0 }">-</span>
            <el-input-number class="num" :controls="false" v-model="orderData.qty" :min="1"
              :disabled="basicInfo.allow_qty === 0">
            </el-input-number>
            <span class="add" @click="addQty" :class="{disabled: basicInfo.allow_qty === 0 }">+</span>
          </div>
        </div>
      </div>
      <div class="footer-total">
        <div class="left">@{{lang.shoppingCar_tip_text3}}</div>
        <div class="right" v-loading="dataLoading">
          <span>@{{commonData.prefix}} @{{totalPrice | filterMoney}}</span>
          <el-popover placement="top-start" width="200" trigger="hover" v-if="original_price !=totalPrice">
            <div class="show-config-list">
              <p v-if="clDiscount * 1 !== 0">@{{lang.shoppingCar_tip_text2}}：@{{commonData.prefix}} @{{
                clDiscount |
                filterMoney }}</p>
              <p v-if="isShowPromo && isUseDiscountCode">
                @{{lang.shoppingCar_tip_text4}}：@{{commonData.prefix}} @{{ code_discount | filterMoney }}
              </p>
              <p v-if="customfield.event_promotion">@{{lang.goods_text4}}：@{{commonData.prefix}} @{{
                eventData.discount | filterMoney }}
              </p>
            </div>
            <i class="el-icon-warning-outline total-icon" slot="reference"></i>
          </el-popover>
          <p class="original-price" v-if="original_price !=totalPrice">@{{commonData.prefix}}
            @{{original_price.toFixed(2) | filterMoney}}
          </p>
          <!-- 优惠码 -->
          <div class="discount-box">
            <discount-code v-if="isShowPromo && !customfield.promo_code " @get-discount="getDiscount(arguments)"
              scene='new' :product_id='id' :qty="orderData.qty" :amount="onePrice"
              :billing_cycle_time="orderData.duration">
            </discount-code>
            <div v-if="customfield.promo_code" class="discount-codeNumber">
              @{{ customfield.promo_code }}
              <i class="el-icon-circle-close remove-discountCode" @click="removeDiscountCode()"></i>
            </div>
            <!-- 活动插件 -->
            <event-code v-if="isShowFull" :product_id='id' :qty="orderData.qty" :amount="onePrice"
              :billing_cycle_time="orderData.duration" @change="eventChange">
            </event-code>
          </div>
        </div>
      </div>

    </div>
    <!-- 需读 -->
    <!-- 购买按钮 -->
    <div class="f-btn ifram-hiden">
      <div class="buy-btn" @click="handlerCart" :loading="submitLoading">@{{calcCartName}}</div>
    </div>
  </div>
</div>
