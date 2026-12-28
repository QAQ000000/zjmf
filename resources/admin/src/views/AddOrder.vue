<template>
<div class="box">
  <h2>{{ $lang.add_order }}</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col class="order-info" :md="24" :lg="16" :xl="16">
      <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
        <el-form-item :label="$lang.client" prop="uid">
          <el-autocomplete :style='{   width: "260px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="formData.username">
            <template slot-scope="{ item: customer }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ customer.username }}</span>
                  <span>{{ customer.companyname ? " (" + customer.companyname + ")" : "" }}</span>
                  <span>{{ customer.id ? " - #" + customer.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ customer.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item :label="$lang.payment_mode" prop="payment">
          <span slot="label">&#32;{{ $lang.payment_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.payment_mode_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/payment-interface" }' target="_blank"><el-link type="primary">{{ $lang.set_payment_mode }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="formData.payment">
            <el-option v-for="(gateway, index) in paymentOptions" :key="index" :label="gateway.title" :value="gateway.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.promotion_code" prop="promo_code">
          <span slot="label">&#32;{{ $lang.promotion_code }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.promotion_code_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_promotion_code" clearable="" filterable="" v-model="formData.promo_code" @change="orderGetTotal">
            <el-option-group v-for="(promotionGroup, groupIndex) in promo_codeOptions" :key="groupIndex" :label="promotionGroup.promo_codeGroupName">
              <el-option v-for="promotion in promotionGroup.child" :key="promotion.id" :label="promotion.promo_desc" :value="promotion.code"></el-option>
            </el-option-group>
          </el-select>
          <el-button class="mlpage-10" size="small" icon="el-icon-plus" @click="promo_codeDialogVisiable = true">{{ $lang.add_promotion_code }}&#32;</el-button>
        </el-form-item>
        <el-form-item label="" prop="">
          <el-checkbox :true-label="1" :false-label="0" v-model="formData.admingenerateinvoice">{{ $lang.generated_bills }}</el-checkbox>
        </el-form-item>
        <div v-for="(productItem, o) in productArr" :key="o">
          <el-divider></el-divider>
          <h4>{{ productItem.name ? productItem.name : $lang.product_service }}<i v-if="0 !== o" class="el-icon-delete ml-10 cursor-pointer" @click="deleteProduct(o)"></i></h4>
          <el-form-item :label="$lang.product_service" :prop='"pid[" + productItem.id + "+]"'>
            <span slot="label">&#32;{{ $lang.product_service }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_product }}。</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "product-server" }' target="_blank"><el-link type="primary">{{ $lang.go_configuration_product }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_product_service" filterable="" @change="productSelectChange(productItem.id, o)" v-model="productItem.id">
              <el-option-group v-for="productGroup in productGroupOptions" :key="productGroup.id" :label="productGroup.name">
                <el-option v-for="product in productGroup.product" :key="product.id" :label="product.name" :value="product.id"></el-option>
              </el-option-group>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.payment_period" :prop='"cycle[" + productItem.id + "+]"'>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_payment_period" :disabled="!productItem.cycleListOptions.length" @change="productCycleChange(productItem)" v-model="productItem.cycle">
              <el-option v-for="(cycle, index) in productItem.cycleListOptions" :key="index" :label="cycle.label" :value="cycle.value"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.amount" prop="">
            <el-input-number :style='{   width: "260px" }' size="small" :controls="false" controls-position="right" :min="1" :precision="0" :placeholder="$lang.enter_amount" clearable="" @change="orderGetTotal" v-model="productItem.qty"></el-input-number>
          </el-form-item>
          <el-form-item :label="$lang.inside_price_first" prop="">
            <el-input-number :style='{   width: "260px",   textAlign: "left" }' size="small" :controls="false" controls-position="right" :precision="2" :placeholder="$lang.enter_inside_price" clearable="" @change="orderGetTotal" v-model="productItem.interior_price"></el-input-number>{{ $lang.enter_inside_hint }}
            <div v-if="promotionOverridden(productItem)" class="text-warning">{{ quoteText.override }}</div>
          </el-form-item>
          <el-form-item :label="$lang.inside_price_renew" prop=""><el-input-number :style='{   width: "260px",   textAlign: "left" }' size="small" :controls="false" controls-position="right" :precision="2" :placeholder="$lang.enter_inside_price" clearable="" @change="orderGetTotal" v-model="productItem.interior_price_renew"></el-input-number>{{ $lang.enter_inside_hint }}&#32;</el-form-item>
          <h4 v-show="productItem.optionArr.length">{{ $lang.configurable_options }}</h4>
          <template v-for="(optionItem, n) in productItem.optionArr">
            <el-form-item v-if="20 != optionItem.option_type" :key='"option1" + n' :label="optionItem.option_name">
              <el-select v-if="1 === optionItem.option_type || 6 === optionItem.option_type || 8 === optionItem.option_type || 10 === optionItem.option_type || 13 === optionItem.option_type" :style='{   width: "260px" }' size="small" clearable="" @change="orderGetTotal" v-model="optionItem.option_value">
                <el-option v-for="(choice, index) in optionItem.child" :key='"Dropdown" + index' :label="choice.option_name" :value="choice.id"></el-option>
              </el-select>
              <el-radio v-for="(choice, index) in optionItem.child" v-show="optionItem.option_type === 2" :key='"Radio" + index' :label="choice.id" @change="orderGetTotal" v-model="optionItem.option_value">{{ choice.option_name }}&#32;</el-radio>
              <el-checkbox v-for="(choice, index) in optionItem.child" v-show="optionItem.option_type === 3" :key='"yes/no" + index' :true-label="choice.id" :false-label="void 0" @change="orderGetTotal" v-model="optionItem.option_value">{{ choice.option_name }}</el-checkbox>
              <el-slider v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(optionItem.option_type)" class="qty-slider" :style='{   width: screenWidth &gt; 768 ? "30%" : "100%" }' :min="optionItem.qty_minimum" :max="optionItem.qty_maximum" :disabled="optionItem.qty_minimum === optionItem.qty_maximum" @change="orderGetTotal" v-model="optionItem.option_value"></el-slider>
              <el-input-number v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(optionItem.option_type)" class="ml-10" style="width: 100px" size="mini" :min="optionItem.qty_minimum" :max="optionItem.qty_maximum" :controls="true" :precision="0" :disabled="optionItem.qty_minimum === optionItem.qty_maximum" @change="orderGetTotal" v-model="optionItem.option_value"></el-input-number>
              <el-cascader v-if="5 === optionItem.option_type || 12 === optionItem.option_type" :style='{   width: "260px" }' :options="optionItem.child" :props='{   expandTrigger: "hover" }' @change="orderGetTotal" v-model="optionItem.option_value"></el-cascader>
            </el-form-item>
            <template v-if="20 === optionItem.option_type">
              <el-form-item :key='"configItem" + n' :label="optionItem.option_name">
                <el-select size="small" @change="getLinkAgeList(productItem, optionItem)" v-model="optionItem.option_value">
                  <el-option v-for="(choice, index) in optionItem.sub" :key='"Dropdown" + index' :label="choice.option_name" :value="choice.id"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item v-for="(configItemTwo, n) in optionItem.son" :key='"configItemTwo" + n' :label="configItemTwo.option_name">
                <el-select size="small" @change="getLinkAgeList(productItem, configItemTwo, optionItem)" v-model="configItemTwo.option_value">
                  <el-option v-for="(choice, index) in configItemTwo.sub" :key='"DropdownTwo" + index' :label="choice.option_name" :value="choice.id"></el-option>
                </el-select>
              </el-form-item>
            </template>
          </template>
          <h4 v-show="productItem.customFieldsArr.length">{{ $lang.custom_field }}</h4>
          <el-form-item v-for="(customFieldsItem, o) in productItem.customFieldsArr" :key="o" :label="customFieldsItem.fieldname">
            <el-select v-if='"dropdown" === customFieldsItem.fieldtype' :style='{   width: "260px" }' size="small" :placeholder="customFieldsItem.description" clearable="" @change="orderGetTotal" v-model="customFieldsItem.fieldvalue">
              <el-option v-for="(choice, index) in customFieldsItem.dropdown_option" :key="index" :label="choice" :value="choice"></el-option>
            </el-select>
            <el-input v-if='"password" === customFieldsItem.fieldtype || "textarea" === customFieldsItem.fieldtype || "text" === customFieldsItem.fieldtype || "link" === customFieldsItem.fieldtype' :style='{   width: "260px" }' size="small" :type="customFieldsItem.fieldtype" :placeholder="customFieldsItem.description" clearable="" @input="orderGetTotal" v-model="customFieldsItem.fieldvalue"></el-input>
            <el-checkbox v-if='"tickbox" === customFieldsItem.fieldtype' @change="orderGetTotal" v-model="customFieldsItem.fieldvalue"></el-checkbox>
          </el-form-item>
          <h4 v-if="productItem.dcimOsOptions.length">{{ $lang.rubik_cube_dcim }}</h4>
          <el-form-item v-if="productItem.dcimOsOptions.length" :label="$lang.dcim_operating_system">
            <el-select :style='{   width: "25%" }' size="small" @change="dcimSelectChange(productItem)" v-model="productItem.dcimOsId">
              <el-option v-for="(system, index) in productItem.dcimOsOptions" :key="index" :label="system.name" :value="system.id"></el-option>
            </el-select>
            <el-select :style='{   width: "50%",   marginLeft: "20px" }' size="small" v-model="productItem.dcimOsVersionId">
              <el-option v-for="(version, index) in productItem.dcimOsVersionOptions" :key="index" :label="version.name" :value="version.id"></el-option>
            </el-select>
          </el-form-item>
        </div>
        <el-form-item>
          <el-button size="small" icon="el-icon-circle-plus-outline" @click="addOtherProduct">{{ $lang.add_other_products }}</el-button>
        </el-form-item>
      </el-form>
    </el-col>
    <el-col style="position: sticky; top: 0" :md="24" :lg="8" :xl="8">
      <el-card shadow="always">
        <h3 class="tac" style="margin-top: 0">{{ $lang.order_detail }}</h3>
        <el-row>
          <el-col v-if="!asyncOrderData" class="tac product-order" :span="24">
            <span v-if="quoteLoading">{{ $lang.loading }}</span>
            <el-button v-else-if="quotePayload" type="text" @click="orderGetTotal">{{ quoteText.retry }}</el-button>
            <span v-else>{{ $lang.unselected_item }}</span>
          </el-col>
          <div v-if="asyncOrderData">
            <el-col v-for="(quotedProduct, productIndex) in asyncOrderData.products" :key="productIndex" class="product-order" :span="24">
              <el-col :span="12">
                <span class="font-14-color-999">&#32;{{ quotedProduct.name ? quotedProduct.name : $lang.product_service }}×{{ quotedProduct.qty }}</span>
                <div class="pay-cycle">{{ quotedProduct.billingcycle_zh }}</div>
              </el-col>
              <el-col class="tar font-14-color-495057" :span="12">&#32;{{ asyncOrderData.currency.prefix + quotedProduct.product_price + asyncOrderData.currency.suffix }}&#32;<span v-if="+quotedProduct.product_setup_fee"> + {{ asyncOrderData.currency.prefix + quotedProduct.product_setup_fee + asyncOrderData.currency.suffix }}{{ $lang.installation_fee }}&#32;</span></el-col>
              <el-col v-if="quotedProduct.child.length" class="fs-14 mt-10" :span="24">
                <div v-for="(quotedOption, optionIndex) in quotedProduct.child" :key="optionIndex">
                  <el-row>
                    <el-col class="font-14-color-999" style="text-align: left" :span="11"> » {{ quotedOption.option_name }}: {{ quotedOption.suboption_name }}&#32;</el-col>
                    <el-col style="visibility: hidden" :span="2"> 占位 </el-col>
                    <el-col class="font-14-color-495057" style="text-align: right" :span="11">&#32;{{ quotedOption.qty ? quotedOption.qty + "×" : "" }}{{ asyncOrderData.currency.prefix + quotedOption.suboption_price + asyncOrderData.currency.suffix }}&#32;<span v-if="+quotedOption.suboption_setup_fee"> + {{ asyncOrderData.currency.prefix + quotedOption.suboption_setup_fee + asyncOrderData.currency.suffix }}{{ $lang.installation_fee }}&#32;</span></el-col>
                  </el-row>
                </div>
              </el-col>
              <el-col v-if='!["onetime", "ontrial", "free"].includes(quotedProduct.billingcycle)' class="mt-10" :span="24">
                <el-col class="font-14-color-999" :span="12">{{ $lang.circulation_favorable }}</el-col>
                <el-col class="tar font-14-color-495057" :span="12">&#32;{{ asyncOrderData.currency.prefix + quotedProduct.product_price_total_recurring + asyncOrderData.currency.suffix }}&#32;</el-col>
              </el-col>
            </el-col>
          </div>
          <el-col :span="24">
            <el-col class="sub-total font-14-color-999" :span="12">{{ $lang.subtotal }}</el-col>
            <el-col class="tar sub-total font-14-color-343a40" :span="12">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.subtotal + asyncOrderData.currency.suffix : "—" }}&#32;</el-col>
            <el-row v-if="asyncOrderData &amp;&amp; asyncOrderData.saleproducts">
              <el-col class="sub-total font-14-color-999" :span="12">{{ $lang.have_discount }}</el-col>
              <el-col class="tar sub-total font-14-color-343a40" :span="12">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.saleproducts + asyncOrderData.currency.suffix : "0.00" }}&#32;</el-col>
            </el-row>
          </el-col>
          <el-col v-if='asyncOrderData &amp;&amp; "0.00" !== asyncOrderData.discount' :span="24">
            <el-col class="sub-total font-14-color-999" :span="12">{{ $lang.promotional_discounts }}</el-col>
            <el-col class="tar sub-total font-14-color-343a40" :span="12">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.discount + asyncOrderData.currency.suffix : "0.00" }}&#32;</el-col>
          </el-col>
          <el-col :span="24">
            <el-col :span="12">
              <h3 class="total font-14-color-999">{{ $lang.total }}</h3>
            </el-col>
            <el-col class="tar" :span="12">
              <h3 class="total font-14-color-343a40">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.total + asyncOrderData.currency.suffix : "—" }}&#32;</h3>
            </el-col>
          </el-col>
          <el-col v-if="asyncOrderData &amp;&amp; asyncOrderData.credit" class="font-14-color-343a40" :span="24">&#32;{{ $lang.available_balance }}{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.credit + asyncOrderData.currency.suffix : "0.00" }}。 </el-col>
          <el-col v-if="asyncOrderData &amp;&amp; asyncOrderData.credit" :span="24">
            <el-radio-group :style='{   width: "100%" }' v-model="formData.use_credit">
              <div class="mt-10">
                <el-radio :label="1">{{ $lang.use_balance }}</el-radio>
              </div>
              <div class="mt-10">
                <el-radio :label="0">{{ $lang.no_use_balance }}</el-radio>
              </div>
            </el-radio-group>
          </el-col>
        </el-row>
        <div class="tac mt-20">
          <el-button size="small" type="primary" :disabled="!asyncOrderData" :loading="submitLoading" @click="submitOrder">{{ $lang.sub_order }}</el-button>
        </div>
      </el-card>
    </el-col>
  </el-row>
  <el-dialog :title="$lang.add_promotion_code" :visible="promo_codeDialogVisiable" width="35%" @update:visible="promo_codeDialogVisiable = $event" @closed="resetForm" @open="promoCodePage">
    <el-form ref="promo_codeForm" :model="promo_codeFormData" :rules="promo_codeFormRules" :label-width="labelWidth">
      <el-row :gutter="15">
        <el-form-item :label="$lang.promotion_code" prop="code">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_promotion_code" clearable="" v-model="promo_codeFormData.code">
            <el-button slot="append" size="small" @click="randomPromo(8)">{{ $lang.create_promotion_code }}</el-button>
          </el-input>
        </el-form-item>
        <el-form-item :label="$lang.type" prop="type">
          <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_type" clearable="" v-model="promo_codeFormData.type">
            <el-option v-for="(label, type) in typeOptions" :key="type" :label="label" :value="type"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.value" prop="value">
          <el-input-number :style='{   width: "100%" }' size="small" :controls="false" v-model="promo_codeFormData.value"></el-input-number>
        </el-form-item>
        <el-form-item :label="$lang.circulation_favorable" prop="recurring">
          <el-checkbox v-model="promo_codeFormData.recurring">{{ $lang.start_using }}</el-checkbox>
        </el-form-item>
        <el-form-item label-width="5%" prop=""> * {{ $lang.add_promotion_code_hint }}&#32;</el-form-item>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="promoLoading" @click="sureHandleClick">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="promo_codeDialogVisiable = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module a673 in js/AddOrder~31ecd969.a4d2b92c.js:1:4787
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("4160");
  requireModule("caad");
  requireModule("d81d");
  requireModule("a434");
  requireModule("b0c0");
  requireModule("a9e3");
  requireModule("4d63");
  requireModule("ac1f");
  requireModule("25f0");
  requireModule("2532");
  requireModule("159b");
  const orderApi = requireModule("af9c");
  const { f: searchOrderCustomers, r: loadPromotionForm, d: saveOrderPromotion,
    q: loadOrderForm, o: loadProductConfiguration, l: quoteOrder, c: createOrder } = orderApi;
  const { g: generatePromotionCode } = requireModule("f235");
  const { d: loadGateways, g: loadPromotions, f: loadProducts } = requireModule("6a8e");
  const serviceApi = requireModule("6e81");
  const { a: loadLinkedOptions } = serviceApi;
  const quoteLabels = {
    CN: { retry: "重新报价", override: "已设置首付价，优惠码不适用于此产品。" },
    HK: { retry: "重新報價", override: "已設定首付價，優惠碼不適用於此產品。" },
    US: { retry: "Retry quote", override: "The first payment override prevents this product from using the promo code." }
  };
  function asList(value) {
    return value && typeof value === "object"
      ? Object.values(value).filter(item => item && typeof item === "object")
      : [];
  }
  function productRow() {
    return {
      id: undefined,
      qty: 1,
      interior_price: undefined,
      interior_price_renew: undefined,
      loadVersion: 0,
      preferredCycle: undefined,
      previousConfig: null,
      ...emptyProductConfig()
    };
  }
  function emptyProductConfig() {
    return {
      name: "",
      cycle: undefined,
      cycleListOptions: [],
      configLoaded: false,
      optionArr: [],
      customFieldsArr: [],
      dcimOsOptions: [],
      dcimOsId: "",
      dcimOsVersionOptions: [],
      dcimOsVersionId: ""
    };
  }
  function configureLinkageOption(option) {
    const sub = asList(option.sub);
    const selected = sub.find(item => Number(item.id) === Number(option.checkSubId));
    return {
      ...option,
      sub,
      option_value: selected?.id
    };
  }
  function configureOption(option, previous) {
    const child = asList(option.child);
    const oldValue = previous?.option_type === option.option_type ? previous.option_value : undefined;
    if ([1, 2, 6, 8, 10, 13].includes(option.option_type)) {
      if (oldValue === "" && previous.child.length) return { ...option, child, option_value: "" };
      return { ...option, child, option_value: child.find(item => item.id === oldValue)?.id ?? child[0]?.id };
    }
    if (option.option_type === 3) {
      return { ...option, child, option_value: child.find(item => item.id === oldValue)?.id };
    }
    if ([4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(option.option_type)) {
      const available = Number.isInteger(oldValue) && oldValue >= option.qty_minimum && oldValue <= option.qty_maximum
        && (oldValue === 0 || child.some(item => oldValue >= item.qty_minimum && oldValue <= item.qty_maximum));
      const minimum = child.length || Number(option.qty_minimum) === 0 ? option.qty_minimum : undefined;
      return { ...option, child, option_value: available ? oldValue : minimum };
    }
    if (option.option_type === 20) {
      return {
        ...configureLinkageOption(option),
        son: asList(option.son).map(configureLinkageOption),
        linkageVersion: 0,
        linkageReady: true
      };
    }
    if (option.option_type === 5 || option.option_type === 12) {
      const groups = option.option_type === 5
        ? child.map(group => ({
          label: group.system, value: group.system, icon: group.ico_url,
          children: asList(group.child).map(item => ({ label: item.version, value: item.id }))
        }))
        : Object.entries(option.child || {}).map(([name, group]) => ({
          label: name, value: name, icon: group?.country_code,
          children: asList(group?.area).map(item => ({ label: item.area_zh, value: item.id }))
        }));
      const first = groups[0];
      const oldId = Array.isArray(oldValue) ? oldValue[oldValue.length - 1] : undefined;
      const selectedGroup = groups.find(group => group.children.some(item => item.value === oldId));
      const value = selectedGroup ? [selectedGroup.value, oldId]
        : first?.children.length ? [first.value, first.children[0].value] : undefined;
      return { ...option, child: groups, option_value: value };
    }
    return { ...option, child, option_value: undefined };
  }
  const orderForm = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_order
      },
      data: function () {
        return {
          quoteVersion: 0,
          quoteLoading: false,
          quoteResult: null,
          quoteText: quoteLabels[window.localStorage?.getItem("zjmf_lang_type")] || quoteLabels.CN,
          screenWidth: window.document.body.clientWidth,
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          itemWidth: window.document.body.clientWidth > 768 ? "50%" : "100%",
          formData: {
            username: "",
            uid: "",
            payment: void 0,
            promo_code: void 0,
            status: "Pending",
            admingenerateinvoice: 1,
            use_credit: 0
          },
          rules: {
            uid: [{
              required: !0,
              message: this.$lang.select_client
            }],
            payment: [{
              required: !0,
              message: this.$lang.select_payment_term,
              trigger: "change"
            }],
            promo_code: [],
            status: []
          },
          uidOptions: [],
          paymentOptions: [],
          promo_codeOptions: [],
          promo_codeDialogVisiable: !1,
          promo_codeFormData: {
            code: void 0,
            type: void 0,
            recurring: !1,
            recurfor: void 0,
            value: void 0
          },
          promo_codeFormRules: {
            code: [{
              required: !0,
              message: this.$lang.enter_promotion_code,
              trigger: "blur"
            }],
            type: [],
            value: [],
            recurring: [],
            recurfor: []
          },
          typeOptions: [],
          statusOptions: [{
            label: this.$lang.to_audit,
            value: "Pending"
          }, {
            label: this.$lang.activated,
            value: "Active"
          }],
          productArr: [productRow()],
          productGroupOptions: [],
          optionSystemNameArr: ["os", "system", "操作系统", "系统"],
          customVerifyLink: !1,
          submitLoading: !1,
          promoLoading: !1
        };
      },
      computed: {
        quotePayload() {
          return this.buildQuotePayload();
        },
        asyncOrderData() {
          if (this.quoteResult && this.quoteResult.payload === this.quotePayload) return this.quoteResult.data;
        }
      },
      methods: {
        // @include ./add-order/linked-options.js
        nullMethod: function () {},
        // @include ./add-order/customer-selection.js
        // @include ./add-order/promotion-code.js
        // @include ./add-order/product-selection.js
        // @include ./add-order/quote-and-submit.js
        async getGetways() {
          const { data } = await loadGateways();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.paymentOptions = data.gateway;
          this.formData.payment = data.gateway.length ? data.gateway[0].name : undefined;
        },
        async getPromoList() {
          const { data } = await loadPromotions();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.promo_codeOptions = [];
          for (const name in data.promo_code) {
            this.promo_codeOptions.push({
              promo_codeGroupName: name,
              child: data.promo_code[name]
            });
          }
          this.promo_codeOptions = this.promo_codeOptions.reverse();
        },
        async getProductList() {
          const { data } = await loadProducts();
          if (data.status !== 200) return false;
          this.productGroupOptions = data.client_groups;
        }
      },
      created() {
        const savedClient = this.$store.state.addOrderInfo;
        const routeClient = this.$route.query;
        if (savedClient?.uid) this.$store.commit("setAddOrderInfo", {});
        const fromRoute = !this.$valIsNull(routeClient.uid);
        this.formData.username = (fromRoute ? routeClient.username : savedClient?.name) || "";
        this.updateClient(fromRoute ? routeClient.uid : savedClient?.uid);
        this.getOrderCreatePageInfo();
        this.getGetways();
        this.getPromoList();
        this.getProductList();
      }
    };
  requireModule("dde0");
  const { a: normalizeComponent } = requireModule("2877");
  exports.default = normalizeComponent(orderForm, __adminRender0, __adminStaticRenderFns0, !1, null, "646ecb1a", null).exports;
}
</script>

<style scoped data-scope="data-v-646ecb1a">
.box::v-deep .el-popover {
  overflow: hidden !important;
}
.order-info {
  padding: 0 10px;
}
.box::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.sub-total,.total {
  margin: 10px 0;
}
.product-order {
  padding: 10px 0;
  border-bottom: 1px dashed #666;
}
.pay-cycle {
  color: #888;
  font-size: 14px;
}
.fs-14 {
  font-size: 14px;
}
.user-email {
  color: #aaa;
}
.mlpage-10 {
  margin-left: 10px !important;
}
.qty-slider {
  float: left;
}
@media screen and (max-width:600px) {
  .mlpage-10 {
    margin-left: 0 !important;
  }
}
.cli_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.font-14-color-999 {
  font-size: 14px;
  color: #999;
}
.font-14-color-495057 {
  font-size: 14px;
  color: #495057;
}
.font-14-color-343a40 {
  font-size: 14px;
  font-weight: 700;
  color: #343a40;
}
</style>
