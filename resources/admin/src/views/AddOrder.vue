<template>
<div class="box">
  <h2>{{ $lang.add_order }}</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col class="order-info" :md="24" :lg="16" :xl="16">
      <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
        <el-form-item :label="$lang.client" prop="uid">
          <el-autocomplete :style='{   width: "260px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="formData.username">
            <template slot-scope="{ item: o }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ o.username }}</span>
                  <span>{{ o.companyname ? " (" + o.companyname + ")" : "" }}</span>
                  <span>{{ o.id ? " - #" + o.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ o.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item :label="$lang.payment_mode" prop="payment">
          <span slot="label">&#32;{{ $lang.payment_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.payment_mode_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/payment-interface" }' target="_blank"><el-link type="primary">{{ $lang.set_payment_mode }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="formData.payment">
            <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.promotion_code" prop="promo_code">
          <span slot="label">&#32;{{ $lang.promotion_code }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.promotion_code_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_promotion_code" clearable="" filterable="" v-model="formData.promo_code">
            <el-option-group v-for="(t, o) in promo_codeOptions" :key="o" :label="t.promo_codeGroupName">
              <el-option v-for="e in t.child" :key="e.id" :label="e.promo_desc" :value="e.code"></el-option>
            </el-option-group>
          </el-select>
          <el-button class="mlpage-10" size="small" icon="el-icon-plus" @click="promo_codeDialogVisiable = true">{{ $lang.add_promotion_code }}&#32;</el-button>
        </el-form-item>
        <el-form-item label="" prop="">
          <el-checkbox :true-label="1" :false-label="0" v-model="formData.adminorderconf">{{ $lang.order_confirmation }}</el-checkbox>
          <el-checkbox :true-label="1" :false-label="0" v-model="formData.admingenerateinvoice">{{ $lang.generated_bills }}</el-checkbox>
          <el-checkbox :true-label="1" :false-label="0" v-model="formData.adminsendinvoice">{{ $lang.sendmail }}</el-checkbox>
        </el-form-item>
        <div v-for="(productItem, o) in productArr" :key="o">
          <el-divider></el-divider>
          <h4>{{ productItem.name ? productItem.name : $lang.product_service }}<i v-if="0 !== o" class="el-icon-delete ml-10 cursor-pointer" @click="deleteProduct(o)"></i></h4>
          <el-form-item :label="$lang.product_service" :prop='"pid[" + productItem.id + "+]"'>
            <span slot="label">&#32;{{ $lang.product_service }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_product }}。</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "product-server" }' target="_blank"><el-link type="primary">{{ $lang.go_configuration_product }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_product_service" filterable="" @change="productSelectChange(productItem.id, o)" v-model="productItem.id">
              <el-option-group v-for="t in productGroupOptions" :key="t.id" :label="t.name">
                <el-option v-for="e in t.product" :key="e.id" :label="e.name" :value="e.id"></el-option>
              </el-option-group>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.payment_period" :prop='"cycle[" + productItem.id + "+]"'>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_payment_period" :disabled="!productItem.cycleListOptions.length" @change="productCycleChange(productItem)" v-model="productItem.cycle">
              <el-option v-for="(e, t) in productItem.cycleListOptions" :key="t" :label="e.label" :value="e.value"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.amount" prop="">
            <el-input-number :style='{   width: "260px" }' size="small" :controls="false" controls-position="right" :min="1" :precision="0" :placeholder="$lang.enter_amount" clearable="" @change="orderGetTotal" v-model="productItem.qty"></el-input-number>
          </el-form-item>
          <el-form-item :label="$lang.inside_price_first" prop=""><el-input-number :style='{   width: "260px",   textAlign: "left" }' size="small" :controls="false" controls-position="right" :precision="2" :placeholder="$lang.enter_inside_price" clearable="" @change="orderGetTotal" v-model="productItem.interior_price"></el-input-number>{{ $lang.enter_inside_hint }}&#32;</el-form-item>
          <el-form-item :label="$lang.inside_price_renew" prop=""><el-input-number :style='{   width: "260px",   textAlign: "left" }' size="small" :controls="false" controls-position="right" :precision="2" :placeholder="$lang.enter_inside_price" clearable="" @change="orderGetTotal" v-model="productItem.interior_price_renew"></el-input-number>{{ $lang.enter_inside_hint }}&#32;</el-form-item>
          <h4 v-show="productItem.optionArr.length">{{ $lang.configurable_options }}</h4>
          <template v-for="(optionItem, n) in productItem.optionArr">
            <el-form-item v-if="20 != optionItem.option_type" :key='"option1" + n' :label="optionItem.option_name">
              <el-select v-if="1 === optionItem.option_type || 6 === optionItem.option_type || 8 === optionItem.option_type || 10 === optionItem.option_type || 13 === optionItem.option_type" :style='{   width: "260px" }' size="small" clearable="" @change="orderGetTotal" v-model="optionItem.option_value">
                <el-option v-for="(e, t) in optionItem.child" :key='"Dropdown" + t' :label="e.option_name" :value="e.id"></el-option>
              </el-select>
              <el-radio v-for="(t, n) in optionItem.child" v-show="optionItem.option_type === 2" :key='"Radio" + n' :label="t.id" @change="orderGetTotal" v-model="optionItem.option_value">{{ t.option_name }}&#32;</el-radio>
              <el-checkbox v-for="(t, n) in optionItem.child" v-show="optionItem.option_type === 3" :key='"yes/no" + n' :true-label="t.id" :false-label="void 0" @change="orderGetTotal" v-model="optionItem.option_value">{{ t.option_name }}</el-checkbox>
              <el-slider v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(optionItem.option_type)" class="qty-slider" :style='{   width: screenWidth &gt; 768 ? "30%" : "100%" }' :min="optionItem.qty_minimum" :max="optionItem.qty_maximum" :disabled="optionItem.qty_minimum === optionItem.qty_maximum" @change="orderGetTotal" v-model="optionItem.option_value"></el-slider>
              <el-input-number v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(optionItem.option_type)" class="ml-10" style="width: 100px" size="mini" :min="optionItem.qty_minimum" :max="optionItem.qty_maximum" :controls="true" :precision="0" :disabled="optionItem.qty_minimum === optionItem.qty_maximum" @change="orderGetTotal" v-model="optionItem.option_value"></el-input-number>
              <el-cascader v-if="5 === optionItem.option_type || 12 === optionItem.option_type" :style='{   width: "260px" }' :options="optionItem.child" :props='{   expandTrigger: "hover" }' @change="orderGetTotal" v-model="optionItem.option_value"></el-cascader>
            </el-form-item>
            <template v-if="20 === optionItem.option_type">
              <el-form-item :key='"configItem" + n' :label="optionItem.option_name">
                <el-select size="small" @change="getLinkAgeList(productItem, optionItem)" v-model="optionItem.option_value">
                  <el-option v-for="(e, t) in optionItem.sub" :key='"Dropdown" + t' :label="e.option_name" :value="e.id"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item v-for="(configItemTwo, n) in optionItem.son" :key='"configItemTwo" + n' :label="configItemTwo.option_name">
                <el-select size="small" @change="getLinkAgeList(productItem, configItemTwo, optionItem)" v-model="configItemTwo.option_value">
                  <el-option v-for="(e, t) in configItemTwo.sub" :key='"DropdownTwo" + t' :label="e.option_name" :value="e.id"></el-option>
                </el-select>
              </el-form-item>
            </template>
          </template>
          <h4 v-show="productItem.customFieldsArr.length">{{ $lang.custom_field }}</h4>
          <el-form-item v-for="(customFieldsItem, o) in productItem.customFieldsArr" :key="o" :label="customFieldsItem.fieldname">
            <el-select v-if='"dropdown" === customFieldsItem.fieldtype' :style='{   width: "260px" }' size="small" :placeholder="customFieldsItem.description" clearable="" @change="orderGetTotal" v-model="customFieldsItem.fieldvalue">
              <el-option v-for="(e, t) in customFieldsItem.dropdown_option" :key="t" :label="e" :value="e"></el-option>
            </el-select>
            <el-input v-if='"password" === customFieldsItem.fieldtype || "textarea" === customFieldsItem.fieldtype || "text" === customFieldsItem.fieldtype || "link" === customFieldsItem.fieldtype' :style='{   width: "260px" }' size="small" :type="customFieldsItem.fieldtype" :placeholder="customFieldsItem.description" clearable="" @input="orderGetTotal" v-model="customFieldsItem.fieldvalue"></el-input>
            <el-checkbox v-if='"tickbox" === customFieldsItem.fieldtype' @change="orderGetTotal" v-model="customFieldsItem.fieldvalue"></el-checkbox>
          </el-form-item>
          <h4 v-if="productItem.dcimOsOptions.length">{{ $lang.rubik_cube_dcim }}</h4>
          <el-form-item v-if="productItem.dcimOsOptions.length" :label="$lang.dcim_operating_system">
            <el-select :style='{   width: "25%" }' size="small" @change="dcimSelectChange(productItem)" v-model="productItem.dcimOsId">
              <el-option v-for="(e, t) in productItem.dcimOsOptions" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
            <el-select :style='{   width: "50%",   marginLeft: "20px" }' size="small" v-model="productItem.dcimOsVersionId">
              <el-option v-for="(e, t) in productItem.dcimOsVersionOptions" :key="t" :label="e.name" :value="e.id"></el-option>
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
          <el-col v-if="!asyncOrderData" class="tac product-order" :span="24">{{ $lang.unselected_item }}</el-col>
          <div v-if="asyncOrderData">
            <el-col v-for="(t, o) in asyncOrderData.products" :key="o" class="product-order" :span="24">
              <el-col :span="12">
                <span class="font-14-color-999">&#32;{{ t.name ? t.name : $lang.product_service }}×{{ t.qty }}</span>
                <div class="pay-cycle">{{ t.billingcycle_zh }}</div>
              </el-col>
              <el-col class="tar font-14-color-495057" :span="12">&#32;{{ asyncOrderData.currency.prefix + t.product_price + asyncOrderData.currency.suffix }}&#32;<span v-if="+t.product_setup_fee"> + {{ asyncOrderData.currency.prefix + t.product_setup_fee + asyncOrderData.currency.suffix }}{{ $lang.installation_fee }}&#32;</span></el-col>
              <el-col v-if="t.child.length" class="fs-14 mt-10" :span="24">
                <div v-for="(t, o) in t.child" :key="o">
                  <el-row>
                    <el-col class="font-14-color-999" style="text-align: left" :span="11"> » {{ t.option_name }}: {{ t.suboption_name }}&#32;</el-col>
                    <el-col style="visibility: hidden" :span="2"> 占位 </el-col>
                    <el-col class="font-14-color-495057" style="text-align: right" :span="11">&#32;{{ t.qty ? t.qty + "×" : "" }}{{ asyncOrderData.currency.prefix + t.suboption_price + asyncOrderData.currency.suffix }}&#32;<span v-if="+t.suboption_setup_fee"> + {{ asyncOrderData.currency.prefix + t.suboption_setup_fee + asyncOrderData.currency.suffix }}{{ $lang.installation_fee }}&#32;</span></el-col>
                  </el-row>
                </div>
              </el-col>
              <el-col v-if='!["onetime", "ontrial", "free"].includes(t.billingcycle)' class="mt-10" :span="24">
                <el-col class="font-14-color-999" :span="12">{{ $lang.circulation_favorable }}</el-col>
                <el-col class="tar font-14-color-495057" :span="12">&#32;{{ asyncOrderData.currency.prefix + t.product_price_total_recurring + asyncOrderData.currency.suffix }}&#32;</el-col>
              </el-col>
            </el-col>
          </div>
          <el-col :span="24">
            <el-col class="sub-total font-14-color-999" :span="12">{{ $lang.subtotal }}</el-col>
            <el-col class="tar sub-total font-14-color-343a40" :span="12">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.subtotal + asyncOrderData.currency.suffix : "0.00" }}&#32;</el-col>
            <el-row v-if="youhuiFlag">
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
              <h3 class="total font-14-color-343a40">&#32;{{ asyncOrderData ? asyncOrderData.currency.prefix + asyncOrderData.total + asyncOrderData.currency.suffix : "0.00" }}&#32;</h3>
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
          <el-button size="small" type="primary" :loading="submitLoading" @click="submitOrder">{{ $lang.sub_order }}</el-button>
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
            <el-option v-for="(e, t) in typeOptions" :key="t" :label="e" :value="t"></el-option>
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
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var o = __adminRender0,
    n = __adminStaticRenderFns0,
    a = (r("4160"), r("caad"), r("d81d"), r("a434"), r("b0c0"), r("a9e3"), r("4d63"), r("ac1f"), r("25f0"), r("2532"), r("159b"), r("96cf"), r("1da1")),
    i = r("af9c");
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
  var c = r("f235"),
    l = r("6a8e"),
    u = r("6e81"),
    d = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_order
      },
      data: function () {
        return {
          quoteVersion: 0,
          youhuiFlag: !1,
          screenWidth: window.document.body.clientWidth,
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          itemWidth: window.document.body.clientWidth > 768 ? "50%" : "100%",
          formData: {
            username: "",
            uid: "",
            payment: void 0,
            promo_code: void 0,
            status: "Pending",
            adminorderconf: 1,
            admingenerateinvoice: 1,
            adminsendinvoice: 1,
            use_credit: 0,
            ops: []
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
          asyncOrderData: void 0,
          customVerifyLink: !1,
          submitLoading: !1,
          promoLoading: !1
        };
      },
      methods: {
        async getLinkAgeList(row, option, parent = option) {
          const loadVersion = row.loadVersion;
          const uid = this.formData.uid;
          const billingcycle = row.cycle;
          const linkageVersion = ++parent.linkageVersion;
          parent.linkageReady = false;
          this.clearQuote();
          const current = () => this.productArr.includes(row) && row.loadVersion === loadVersion
            && this.formData.uid === uid && row.cycle === billingcycle
            && parent.linkageVersion === linkageVersion;
          try {
            const { data } = await u["a"]({
              pid: row.id,
              uid: uid || undefined,
              billingcycle,
              cid: option.id,
              sub_id: option.option_value
            });
            if (!current()) return;
            if (data?.status !== 200) {
              this.$message.error(data?.msg || this.$lang.request_failed);
              return;
            }
            parent.son = asList(asList(data.data)[0]?.son).map(configureLinkageOption);
            parent.linkageReady = true;
            this.orderGetTotal();
          } catch (error) {
            if (current() && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
        nullMethod: function () {},
        clearUid() {
          return this.updateClient("");
        },
        handleSelect(client) {
          if (client.type === "notFound") return;
          this.formData.username = client.username;
          return this.updateClient(client.id);
        },
        updateClient(uid) {
          if (String(uid || "") === String(this.formData.uid)) return;
          this.formData.uid = uid || "";
          this.clearQuote();
          return Promise.all(this.productArr.filter(row => row.id).map(row => this.loadProduct(row)));
        },
        querySearchAsync: function (e, t) {
          var r = this;
          return Object(a["a"])(regeneratorRuntime.mark(function o() {
            var n, a, s;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return o.next = 2, Object(i["f"])(e);
                case 2:
                  if (n = o.sent, a = n.data, 200 === a.status) {
                    o.next = 7;
                    break;
                  }
                  return r.$message.error(a.msg), o.abrupt("return");
                case 7:
                  a.data.length ? t(a.data) : (s = [{
                    username: r.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(s));
                case 8:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        async getOrderCreatePageInfo(flag, pid, uid = this.formData.uid) {
          try {
            const { data } = await i["q"]({
              uid: uid || undefined,
              pid,
              flag: flag || undefined
            });
            if (!data || (data.status != null && data.status !== 200)) {
              throw new Error(data?.msg || this.$lang.request_failed);
            }
            if (flag) {
              const cycles = data.data?.product?.cycle;
              if (!Array.isArray(cycles)) throw new Error(this.$lang.request_failed);
              return cycles.filter(cycle => typeof cycle?.value === "string" && cycle.value !== "");
            }
            const users = asList(data.data?.users);
            const defaultUser = data.data?.default;
            if (defaultUser?.id && !users.some(user => user.id === defaultUser.id)) {
              users.push(defaultUser);
            }
            this.uidOptions = users;
          } catch (error) {
            if (flag) throw error;
            if (!error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
        promoCodePage: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["r"])();
                case 2:
                  r = t.sent, o = r.data, 200 !== o.status ? e.$message.error(o.msg) : e.typeOptions = o.type;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        randomPromo: function (e) {
          for (var t = "", r = parseInt(e), o = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], n = 0; n < r; n++) {
            var a = Math.floor(62 * Math.random());
            t += o[a];
          }
          var i = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            s = new RegExp(i);
          s.test(t) ? this.promo_codeFormData.code = t : this.randomPromo(e);
        },
        getPromo: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["g"])();
                case 2:
                  r = t.sent, o = r.data, e.promo_codeFormData.code = o.rand;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        sureHandleClick: function () {
          var e = this;
          this.$refs.promo_codeForm.validate(function () {
            var t = Object(a["a"])(regeneratorRuntime.mark(function t(r) {
              var o, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.promo_codeFormData.recurring = Boolean(e.promo_codeFormData.recurring), e.promoLoading = !0, t.next = 6, Object(i["d"])(e.promo_codeFormData);
                  case 6:
                    o = t.sent, n = o.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getOrderCreatePageInfo(), e.promo_codeDialogVisiable = !1, e.formData.promo_code = e.promo_codeFormData.code, e.orderGetTotal()), e.promoLoading = !1;
                  case 10:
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
        resetForm: function () {
          this.$refs.promo_codeForm.resetFields();
        },
        async productSelectChange(pid, index) {
          const row = this.productArr[index];
          if (!row || row.id !== pid) return;
          row.preferredCycle = undefined;
          row.previousConfig = null;
          return this.loadProduct(row, {newProduct: true});
        },
        productCycleChange(row) {
          return this.loadProduct(row, {selectedCycle: row.cycle});
        },
        async loadProduct(row, {newProduct = false, selectedCycle} = {}) {
          const pid = row.id;
          const uid = this.formData.uid;
          const loadVersion = ++row.loadVersion;
          if (!newProduct && row.configLoaded) {
            row.previousConfig = {
              options: row.optionArr,
              fields: row.customFieldsArr,
              osId: row.dcimOsId,
              osVersion: row.dcimOsVersionId
            };
          }
          const previous = row.previousConfig;
          const cyclesBeforeChange = row.cycleListOptions;
          Object.assign(row, emptyProductConfig());
          this.clearQuote();
          if (!pid) return;

          const current = () => this.productArr.includes(row) && row.id === pid
            && row.loadVersion === loadVersion && this.formData.uid === uid;
          try {
            const cycles = selectedCycle !== undefined
              ? cyclesBeforeChange : await this.getOrderCreatePageInfo(1, pid, uid);
            if (!current()) return;
            const preferredCycle = selectedCycle ?? row.preferredCycle;
            const billingcycle = cycles.find(item => item.value === preferredCycle)?.value ?? cycles[0]?.value;
            if (!billingcycle) return;

            if (selectedCycle !== undefined) {
              row.preferredCycle = billingcycle;
              row.cycle = billingcycle;
              row.cycleListOptions = cycles;
            }
            const { data } = await i["o"]({ pid, uid: uid || undefined, billingcycle });
            if (!current()) return;
            if (data?.status !== 200 || !data.product) {
              throw new Error(data?.msg || this.$lang.request_failed);
            }

            const options = asList(data.option).map(option => configureOption(option,
              previous?.options.find(old => old.id === option.id)));
            const customFields = asList(data.custom_fields).map(field => {
              const old = previous?.fields.find(item => item.id === field.id && item.fieldtype === field.fieldtype);
              const fieldvalue = old?.fieldvalue;
              const allowed = field.fieldtype !== "dropdown" || (Array.isArray(field.dropdown_option)
                && field.dropdown_option.includes(fieldvalue));
              return { ...field, fieldvalue: allowed ? fieldvalue : undefined };
            });
            const osOptions = asList(data.os);
            Object.assign(row, {
              name: data.product.name || "",
              cycle: billingcycle,
              preferredCycle: billingcycle,
              cycleListOptions: cycles,
              configLoaded: true,
              optionArr: options,
              customFieldsArr: customFields,
              dcimOsOptions: osOptions,
              dcimOsId: osOptions.find(option => option.id === previous?.osId)?.id ?? osOptions[0]?.id ?? "",
              previousConfig: null
            });
            this.dcimSelectChange(row);
            const previousVersion = row.dcimOsVersionOptions.find(option => option.id === previous?.osVersion);
            if (previousVersion) row.dcimOsVersionId = previousVersion.id;
            this.orderGetTotal();
          } catch (error) {
            if (current() && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || (error?.response ? undefined : error?.message)
                || this.$lang.request_failed);
            }
          }
        },
        dcimSelectChange(row) {
          const system = row.dcimOsOptions.find(option => option.id === row.dcimOsId);
          row.dcimOsVersionOptions = asList(system?.child);
          row.dcimOsVersionId = row.dcimOsVersionOptions[0]?.id ?? "";
        },
        addOtherProduct() {
          this.productArr.push(productRow());
        },
        deleteProduct(index) {
          this.productArr.splice(index, 1);
          this.orderGetTotal();
        },
        rowReady(row) {
          return Boolean(row.id) && row.configLoaded && Boolean(row.cycle)
            && row.cycleListOptions.some(cycle => cycle.value === row.cycle)
            && row.optionArr.every(option => option.linkageReady !== false);
        },
        selectedConfig(row) {
          const config = {};
          for (const option of row.optionArr) {
            let value = option.option_value;
            if (option.option_type === 5 || option.option_type === 12) {
              value = Array.isArray(value) && value.length > 1 ? value[value.length - 1] : undefined;
            }
            if (value != null && value !== "") config[option.id] = value;
            for (const child of option.son || []) {
              if (child.option_value != null && child.option_value !== "") {
                config[child.id] = child.option_value;
              }
            }
          }
          return config;
        },
        selectedCustomFields(row) {
          return Object.fromEntries(row.customFieldsArr.map(field => [field.id, field.fieldvalue]));
        },
        clearQuote() {
          this.asyncOrderData = undefined;
          this.youhuiFlag = false;
          return ++this.quoteVersion;
        },
        async orderGetTotal() {
          const quoteVersion = this.clearQuote();
          const uid = this.formData.uid;
          const rows = this.productArr.filter(row => row.id);
          if (!uid || !rows.length || rows.some(row => !this.rowReady(row))) return;

          const params = {
            pid: rows.map(row => row.id),
            billingcycle: rows.map(row => row.cycle),
            qty: rows.map(row => row.qty),
            configoption: rows.map(row => this.selectedConfig(row)),
            price_override: rows.map(row => row.interior_price),
            price_override_renew: rows.map(row => row.interior_price_renew),
            uid,
            customfield: rows.map(row => this.selectedCustomFields(row)),
            code: this.formData.promo_code
          };
          try {
            const { data } = await i["l"](this.$qs.stringify(params));
            if (quoteVersion !== this.quoteVersion || uid !== this.formData.uid) return;
            if (data?.status !== 200) {
              if (data?.msg === "用户不存在") {
                this.$refs.elForm.validateField("uid", function () {});
              } else {
                this.$message.error(data?.msg || this.$lang.request_failed);
              }
              return;
            }
            this.asyncOrderData = data;
            this.youhuiFlag = Boolean(data.saleproducts);
          } catch (error) {
            if (quoteVersion === this.quoteVersion && uid === this.formData.uid && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
        async submitOrder() {
          if (this.submitLoading) return;
          const uid = this.formData.uid;
          if (!uid) {
            this.$message.warning(this.$lang.select_client);
            return;
          }
          if (!this.productArr[0]?.id) {
            this.$message.warning(this.$lang.select_product);
            return;
          }
          if (this.productArr.some(row => !row.id)) {
            this.$message.warning(this.$lang.select_product_message);
            return;
          }
          if (this.productArr.some(row => !this.rowReady(row))) {
            this.$message.warning(this.$lang.select_payment_period);
            return;
          }

          this.submitLoading = true;
          try {
            const valid = await new Promise(resolve => this.$refs.elForm.validate(resolve));
            if (!valid || this.formData.uid !== uid) return;
            if (this.productArr.some(row => !this.rowReady(row))) {
              this.$message.warning(this.$lang.select_payment_period);
              return;
            }
            this.formData.ops = this.productArr.map(row => {
              const version = row.dcimOsVersionOptions.find(option => option.id === row.dcimOsVersionId);
              return {
                pid: row.id,
                billingcycle: row.cycle,
                qty: row.qty,
                interior_price: row.interior_price,
                interior_price_renew: row.interior_price_renew,
                customfield: this.selectedCustomFields(row),
                configoptions: this.selectedConfig(row),
                os: version ? { [version.id]: version.name } : {}
              };
            });
            const { data } = await i["c"](this.formData);
            if (data?.status !== 200) {
              this.$message.error(data?.msg || this.$lang.request_failed);
              return;
            }
            this.$message.success(data.msg);
            this.$router.push({ path: "order-detail", query: { id: data.data.orderid } });
          } catch (error) {
            if (!error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          } finally {
            this.submitLoading = false;
          }
        },
        checkCustomFields: function (e) {
          var t = new RegExp(/^(((ht|f)tps?):\/\/)?[\w-]+(\.[\w-]+)+([\w.,@?^=%&:/~+#-]*[\w@?^=%&/~+#-])?$/);
          return t.test(e);
        },
        getGetways: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["d"])();
                case 2:
                  if (r = t.sent, o = r.data, 200 === o.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(o.msg), t.abrupt("return");
                case 7:
                  e.paymentOptions = o.gateway, e.formData.payment = o.gateway.length ? o.gateway[0].name : void 0;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getPromoList: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["g"])();
                case 2:
                  if (r = t.sent, o = r.data, 200 === o.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(o.msg), t.abrupt("return");
                case 7:
                  for (n in e.promo_codeOptions = [], o.promo_code) e.promo_codeOptions.push({
                    promo_codeGroupName: n,
                    child: o.promo_code[n]
                  });
                  e.promo_codeOptions = e.promo_codeOptions.reverse();
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getProductList: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["f"])();
                case 2:
                  if (r = t.sent, o = r.data, 200 === o.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.productGroupOptions = o.client_groups;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
    },
    p = d,
    m = (r("dde0"), r("2877")),
    f = Object(m["a"])(p, o, n, !1, null, "646ecb1a", null);
  t["default"] = f.exports;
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
