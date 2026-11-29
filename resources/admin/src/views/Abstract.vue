<template>
<div class="customerabstract">
  <div class="customerabstract_view">
    <el-row :gutter="20">
      <el-col class="el-yz-left" :span="24" :xs="24" :sm="24" :md="5">
        <div class="customerabstract_card">
          <div class="customerabstract_card_header">
            <div class="customerabstract_card_header_title">&#32;{{ summary.username }}&#32;</div>
            <div class="customerabstract_card_header_status" :class="statusClassName" @click="toAddRecords">&#32;{{ statusName }}&#32;</div>
            <div style="margin-left: 10px">
              <div class="fr icon el-icon-edit-outline" slot="reference" @click="toAddRecords"></div>
            </div>
          </div>
          <div class="customerabstract_card_info">
            <div v-if="2 === certificationInfo.type" class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w4">&#32;{{ $lang.enterprise_name }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.companyName.input" :placeholder="$lang.enter_content" v-model="personInfoInput.companyName.text">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.companyName.input = false"></i>
                        </el-input>
                        <span v-else>{{ certificationInfo.company_name ? certificationInfo.company_name : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div v-if="2 === certificationInfo.type" class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w4">{{ $lang.business_license }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.businessLicense.input" :placeholder="$lang.enter_content" v-model="personInfoInput.businessLicense.text">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.businessLicense.input = false"></i>
                        </el-input>
                        <span v-else>{{ certificationInfo.company_organ_code ? certificationInfo.company_organ_code : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div v-if="hasCertificationInfo" class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 3.5px !important">
                    <div class="yz-w5">{{ $lang.name_author }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.submitPeopleName.input" :placeholder="$lang.enter_content" v-model="certificationInfo.name">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click='editUserData("name")'></i>
                        </el-input>
                        <span v-else>{{ certificationInfo.name ? certificationInfo.name : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div v-if="hasCertificationInfo" class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w4">{{ $lang.id_number }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.cardNumber.input" :placeholder="$lang.enter_content" v-model="certificationInfo.idcard">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.cardNumber.input = false"></i>
                        </el-input>
                        <span v-else>{{ certificationInfo.idcard ? certificationInfo.idcard : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
          </div>
          <div v-if="personInfo.plugins_oauth.length" class="oauth_wrapper">
            <div class="oauth_title">{{ $lang.third_party_login }}</div>
            <template v-for="(e, n) in personInfo.plugins_oauth">
              <el-tooltip :key="n" class="item" effect="light" placement="top">
                <div slot="content">{{ e.name }}<br>{{ $lang.nickname }}:{{ e.username || "-" }}</div>
                <div class="oauth_item">
                  <div class="oauth_img">
                    <div class="oauth_img_box" v-html="$safeIconHtml(e.img)"></div>
                  </div>
                </div>
              </el-tooltip>
            </template>
          </div>
          <div class="customerabstract_card_info second">
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.firm }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap">
                        <el-input v-if="personInfoInput.companyCopyName.input" :placeholder="$lang.enter_content" v-model="summary.companyname">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.companyCopyName.input = false"></i>
                        </el-input>
                        <span v-else>{{ summary.companyname }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">QQ</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.QQ.input" :placeholder="$lang.enter_content" v-model="summary.qq">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.QQ.input = false"></i>
                        </el-input>
                        <span v-else>{{ summary.qq }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.cellphone }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.phone.input" :placeholder="$lang.enter_content" v-model="summary.phonenumber">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click='editUserData("phone")'></i>
                        </el-input>
                        <span v-else>{{ summary.phonenumber }}</span>
                      </div>
                    </el-col>
                    <el-col :span="2">
                      <el-tooltip v-if='summary.phonenumber &amp;&amp; "" !== summary.phonenumber' effect="light" :content="$lang.is_bind" placement="right">
                        <div class="icon el-icon-success" style="color: #67c23a"></div>
                      </el-tooltip>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.email }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap">
                        <el-input v-if="personInfoInput.email.input" :placeholder="$lang.enter_content" v-model="summary.email">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click='editUserData("email")'></i>
                        </el-input>
                        <span v-else>&#32;{{ summary.email }}</span>
                      </div>
                    </el-col>
                    <el-col :span="2">
                      <el-tooltip v-if='summary.email &amp;&amp; "" !== summary.email' effect="light" :content="$lang.is_bind" placement="right">
                        <div class="icon el-icon-success" style="color: #67c23a"></div>
                      </el-tooltip>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item" style="margin-top: 20px">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.state }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <div class="card_info_item_content">
                    <el-switch :value="statusSwitch" @change="closeCustomer"></el-switch>
                  </div>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.group }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.group.input" :placeholder="$lang.enter_content" v-model="other_info.groupname">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.group.input = false"></i>
                        </el-input>
                        <span v-else>{{ other_info.groupname }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="item_title_font">{{ $lang.sale }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.sale.input" :placeholder="$lang.enter_content" v-model="summary.saler">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.sale.input = false"></i>
                        </el-input>
                        <span v-else>{{ summary.saler }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w4">{{ $lang.create_time }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.createTime.input" :placeholder="$lang.enter_content" v-model="personInfoInput.createTime.text">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.createTime.input = false"></i>
                        </el-input>
                        <span v-else>{{ other_info.create_time ? $moment(1e3 * other_info.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w4">{{ $lang.register_time }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.gitterTime.input" :placeholder="$lang.enter_content" v-model="other_info.register_time">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.gitterTime.input = false"></i>
                        </el-input>
                        <span v-else>{{ other_info.register_time }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title" style="letter-spacing: 8.5px !important">
                    <div class="yz-w5">{{ $lang.referrer_information }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <span v-if="personInfo.summary.promoter">{{ personInfo.summary.promoter.username }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item" style="margin-top: 20px">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div>{{ $lang.last_login_time }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.lastLoginTime.input" :placeholder="$lang.enter_content" v-model="personInfoInput.lastLoginTime.text">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.lastLoginTime.input = false"></i>
                        </el-input>
                        <span v-else>{{ other_info.last_login ? $moment(1e3 * other_info.last_login).format("YYYY-MM-DD HH:mm") : "-" }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="yz-w6">{{ $lang.last_Login_ip }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <el-input v-if="personInfoInput.lastLoginIp.input" :placeholder="$lang.enter_content" v-model="other_info.last_login_ip">
                          <i class="el-input__icon el-icon-circle-check" slot="suffix" @click="personInfoInput.lastLoginIp.input = false"></i>
                        </el-input>
                        <span v-else>{{ other_info.last_login_ip }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
          </div>
          <div class="customerabstract_card_info second">
            <div class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="yz-w6">{{ $lang.admin_remark }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <span v-if="!editNotes">
                          <span>{{ personInfo.summary.notes }}</span>
                          <i class="el-icon-edit-outline fz-16" style="color: #316eea; cursor: pointer" @click="editNotes = true"></i>
                        </span>
                        <el-input v-if="editNotes" type="textarea" @blur.capture.native="notesChangeSubmit($event)" v-model="personInfo.summary.notes"></el-input>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
            <div v-for="(e, n) in personInfo.customfields" :key='n + "customfields"' class="card_info_item">
              <el-row style="width: 100%">
                <el-col :xs="10" :md="10">
                  <div class="card_info_item_title">
                    <div class="yz-w6">{{ e.fieldname }}</div>
                  </div>
                </el-col>
                <el-col :xs="14" :md="14">
                  <el-row>
                    <el-col :span="22">
                      <div class="card_info_item_content">
                        <span>{{ e.value }}</span>
                      </div>
                    </el-col>
                  </el-row>
                </el-col>
              </el-row>
            </div>
          </div>
          <a style="cursor: pointer" id="customerLogin" :href="currentDomain" target="_blank" @click="function (e) {   return (e.preventDefault(), getJwt(e)); }" @mousedown="rightHandleClick">
            <div class="loginButton-wrapper">
              <el-button style="width: 100%" type="primary">{{ $lang.log_customer }}</el-button>
            </div>
          </a>
        </div>
      </el-col>
      <el-col class="el-yz-right" style="padding-left: 40px" :span="19" :xs="24" :sm="14" :md="19">
        <el-row>
          <el-col :span="19" :xs="24" :lg="5" :md="24">
            <router-link :to='{   path: "/customer-view/tickets",   query: {     id: id   } }'>
              <div class="order-wrapper" style="cursor: pointer">
                <div class="order-wrapper-title">{{ $lang.work_order }}</div>
                <div class="order-content-item">
                  <div class="item-img-wrapper order">
                    <img src="img/yz-fix.ba32e122.png">
                  </div>
                  <div class="item-content">
                    <div class="item-content-title">&#32;{{ $lang.work_singular }}&#32;</div>
                    <div class="item-content-num order">{{ ticket.total }}</div>
                  </div>
                </div>
                <div class="order-content-item">
                  <div class="item-img-wrapper warn">
                    <img src="img/yz-jg.5ece87fe.png">
                  </div>
                  <div class="item-content">
                    <div class="item-content-title">&#32;{{ $lang.in_process }}&#32;</div>
                    <div class="item-content-num warn">{{ ticket.deal }}</div>
                  </div>
                </div>
                <div class="order-content-item">
                  <div class="item-img-wrapper message">
                    <img src="img/yz-message.ccec086b.png">
                  </div>
                  <div class="item-content">
                    <div class="item-content-title">&#32;{{ $lang.replied }}&#32;</div>
                    <div class="item-content-num message">{{ ticket.reply }}</div>
                  </div>
                </div>
                <div class="order-content-item">
                  <div class="item-img-wrapper closed">
                    <img src="img/yz-success.e1686a78.png">
                  </div>
                  <div class="item-content">
                    <div class="item-content-title">&#32;{{ $lang.closed }}&#32;</div>
                    <div class="item-content-num closed">{{ ticket.close }}</div>
                  </div>
                </div>
              </div>
            </router-link>
          </el-col>
          <el-col :span="19" :xs="24" :md="24" :lg="19">
            <div class="cw-wrapper">
              <div class="cw-header">
                <div class="cw-header-title">{{ $lang.financial_bill }}</div>
                <div class="cw-header-button-wrapper">
                  <el-button type="primary" @click="addBillHandleClick">{{ $lang.add_bill }}</el-button>
                </div>
              </div>
              <div class="cw-content-wrapper">
                <el-row style="display: flex; -ms-flex-wrap: wrap; flex-wrap: wrap">
                  <el-col :xs="24" :lg="8" :md="12">
                    <router-link :to='{   path: "/customer-view/transactions",   query: {     id: id   } }'>
                      <div class="cw-content-item" :class="{   active: cwBackBg.totalIn }" style="cursor: pointer" @mouseenter="cwBackBg.totalIn = true" @mouseleave="cwBackBg.totalIn = false">
                        <div class="item-title">&#32;{{ $lang.total_income }}&#32;</div>
                        <div class="item-money-wrapper">&#32;{{ personInfo.intotal }}&#32;</div>
                        <div class="item-num">&#32;{{ accounts_count }}/{{ $lang.every }}&#32;</div>
                      </div>
                    </router-link>
                  </el-col>
                  <el-col :xs="24" :lg="8" :md="12">
                    <router-link :to='{   path: "/customer-view/transactions",   query: {     id: id   } }'>
                      <div class="cw-content-item" :class="{   active: cwBackBg.totalOut }" style="cursor: pointer" @mouseenter="(cwBackBg.totalOut = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.totalOut = false">
                        <div class="item-title">&#32;{{ $lang.total_spend }}&#32;</div>
                        <div class="item-money-wrapper">&#32;{{ personInfo.outtotal }}&#32;</div>
                        <div class="item-num">&#32;{{ personInfo.accounts_out_count }}/{{ $lang.every }}&#32;</div>
                      </div>
                    </router-link>
                  </el-col>
                  <el-col :xs="24" :lg="8" :md="12">
                    <router-link :to='{   path: "/customer-view/bill",   query: {     id: id   } }'>
                      <div class="cw-content-item" :class="{   active: cwBackBg.noPay }" style="cursor: pointer" @mouseenter="(cwBackBg.noPay = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.noPay = false">
                        <div class="item-title">&#32;{{ $lang.not_pay }}&#32;</div>
                        <div class="item-money-wrapper">&#32;{{ unpaid ? unpaid.total : 0 }}&#32;</div>
                        <div class="item-num">&#32;{{ unpaid ? unpaid.num : 0 }}/{{ $lang.every }}&#32;</div>
                      </div>
                    </router-link>
                  </el-col>
                  <el-col :xs="24" :lg="8" :md="12">
                    <div class="cw-content-item" :class="{   active: cwBackBg.upcomingPro }" @mouseenter="(cwBackBg.upcomingPro = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.upcomingPro = false">
                      <div class="item-title">&#32;{{ $lang.maturing_product }}&#32;</div>
                      <div class="item-money-wrapper">&#32;{{ personInfo.being_due_host ? personInfo.being_due_host.total : 0 }}&#32;</div>
                      <div class="item-num">&#32;{{ personInfo.being_due_host ? personInfo.being_due_host.count : 0 }}/{{ $lang.every }}&#32;</div>
                    </div>
                  </el-col>
                  <el-col :xs="24" :lg="8" :md="12">
                    <div class="cw-content-item" :class="{   active: cwBackBg.alredyPro }" @mouseenter="(cwBackBg.alredyPro = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.alredyPro = false">
                      <div class="item-title">&#32;{{ $lang.matured_product }}&#32;</div>
                      <div class="item-money-wrapper">&#32;{{ personInfo.due_host ? personInfo.due_host.total : 0 }}&#32;</div>
                      <div class="item-num">&#32;{{ personInfo.due_host ? personInfo.due_host.count : 0 }}/{{ $lang.every }}&#32;</div>
                    </div>
                  </el-col>
                  <el-col :xs="24" :lg="8" :md="12">
                    <div class="cw-content-item" :class="{   active: cwBackBg.balance }" style="padding-bottom: 20px" @mouseenter="(cwBackBg.balance = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.balance = false">
                      <div class="item-title">&#32;{{ $lang.remain_sum }}&#32;</div>
                      <div class="item-money-wrapper" style="margin-bottom: 6px">&#32;{{ credit }}&#32;</div>
                      <el-button type="danger" round="" @click="toBalance">{{ $lang.manage_balance }}</el-button>
                    </div>
                  </el-col>
                  <el-col v-if="0 != creditLimitData.is_open_credit_limit &amp;&amp; 200 == clApiStatus" :xs="24" :lg="8" :md="12">
                    <div class="cw-content-item" :class="{   active: cwBackBg.Credit }" @mouseenter="(cwBackBg.Credit = true, cwBackBg.totalIn = false)" @mouseleave="cwBackBg.Credit = false">
                      <div class="item-title">&#32;{{ $lang.credits }}&#32;</div>
                      <div class="item-money-wrapper">&#32;{{ creditLimitData.prefix }}{{ creditLimitData.credit_limit_balance }}{{ creditLimitData.suffix }}&#32;</div>
                      <div class="item-num">&#32;{{ $lang.total_amount }}：{{ creditLimitData.prefix }}{{ creditLimitData.credit_limit }}{{ creditLimitData.suffix }}&#32;</div>
                    </div>
                  </el-col>
                </el-row>
              </div>
            </div>
          </el-col>
        </el-row>
        <el-row>
          <el-col :span="24" :xs="24" :sm="24" :md="24">
            <div class="productService-wrapper">
              <div class="productService-header">
                <div class="productService-header-title">{{ $lang.product_service }}</div>
                <div class="productService-header-button">
                  <el-button type="primary" @click="goOrderView">{{ $lang.select_order }}</el-button>
                  <el-button type="primary" @click="goAddOrder">{{ $lang.add_order }}</el-button>
                </div>
              </div>
              <div class="productService-echart-wrapper">
                <el-row :gutter="20">
                  <el-col v-for="(e, n, s) in host_server" :key="s" :span="19" :xs="24" :sm="24" :md="12" :lg="5">
                    <div v-if='"ticket" !== n' class="productService-echart">
                      <div class="echart-wrapper">
                        <echarts :datas="e" :keyword="n"></echarts>
                      </div>
                      <div class="productService-content">
                        <div class="productService-content-text">&#32;{{ e.type_zh }}&#32;</div>
                        <div class="productService-content-status">&#32;{{ $lang.open }}&#32;</div>
                      </div>
                    </div>
                  </el-col>
                </el-row>
              </div>
              <div class="productService-line-wrapper">
                <div v-for="(e, n, s) in host_server" :key="s" class="line-item-wrapper" :style="{   width: e.ratio }">
                  <div v-if='"server" === n' class="line-item" :style='{   backgroundColor: "#316eea" }'></div>
                  <div v-else-if='"hostingaccount" === n' class="line-item" :style='{   backgroundColor: "#8950fc" }'></div>
                  <div v-else-if='"other" === n' class="line-item" :style='{   backgroundColor: "#7dd43c" }'></div>
                  <div v-else-if='"dcimcloud" === n' class="line-item" :style='{   backgroundColor: "#ffa800" }'></div>
                  <div v-else-if='"cdn" === n' class="line-item" :style='{   backgroundColor: "#f64e60" }'></div>
                  <div v-else-if='"dcim" === n' class="line-item" :style='{   backgroundColor: "#46c9ff" }'></div>
                  <div v-else-if='"software" === n' class="line-item" :style='{   backgroundColor: "#47997b" }'></div>
                  <div v-else-if='"cloud" === n' class="line-item" :style='{   backgroundColor: "#e16abb" }'></div>
                </div>
              </div>
              <div class="line-info">
                <div class="info-num">
                  <span style="color: #333333">{{ productUseNum }}</span>
                  <span>/{{ productTotalNum }}</span>
                </div>
                <div class="info-text">{{ $lang.in_use }}</div>
              </div>
              <div class="delete-wrapper" style="display: flex; justify-content: flex-end">
                <div class="fr icon el-icon-delete" style="font-size: 20px; color: #f64e60; cursor: pointer; margin-top: 10px" @click="deleteCustomer"></div>
              </div>
            </div>
          </el-col>
        </el-row>
      </el-col>
    </el-row>
  </div>
  <el-dialog :title="$lang.create_bill" :visible="dialogVisible" width="30%" @update:visible="dialogVisible = $event">
    <div>{{ $lang.charge_account }}</div>
    <div class="mt-20 tac">&#32;{{ $lang.sum }}: <el-input-number size="small" :controls="false" :precision="2" v-model="rechargeAmount"></el-input-number></div>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" @click="creatBillHandleClick">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<div class="echartsWrap">
  <div class="myChart" :id="keyword"></div>
</div>
</legacy-template>

<script>
// Baseline module cc92 in js/CustomerAbstract~31ecd969.19267574.js:8:2586
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var i = __adminRender0,
    s = __adminStaticRenderFns0,
    a = (n("99af"), n("4160"), n("b0c0"), n("a9e3"), n("ac1f"), n("5319"), n("159b"), n("96cf"), n("1da1")),
    r = n("a78e"),
    o = n.n(r),
    c = n("c600"),
    l = n("f6b0"),
    u = n("78e3"),
    d = n("7ded"),
    m = __adminRender1,
    p = __adminStaticRenderFns1,
    f = {
      name: "echerts",
      props: {
        datas: {
          type: Object
        },
        keyword: {
          type: String
        }
      },
      data: function () {
        return {
          otherNum: void 0,
          rollColor: void 0
        };
      },
      methods: {
        rollColorSelect: function () {
          switch (this.keyword) {
            case "server":
              this.rollColor = "#316eea";
              break;
            case "hostingaccount":
              this.rollColor = "#8950fc";
              break;
            case "other":
              this.rollColor = "#7dd43c";
              break;
            case "dcimcloud":
              this.rollColor = "#ffa800";
              break;
            case "cdn":
              this.rollColor = "#f64e60";
              break;
            case "dcim":
              this.rollColor = "#46c9ff";
              break;
            case "software":
              this.rollColor = "#47997b";
              break;
            case "cloud":
              this.rollColor = "#e16abb";
              break;
            default:
              this.rollColor = "";
              break;
          }
        },
        drawLine: function () {
          var t = Number(this.datas.total.substr(4));
          this.otherNum = t - this.datas.active, this.rollColorSelect(), 0 === t && (this.rollColor = "#f3f3f3");
          var e = this.$echarts.init(document.getElementById(this.keyword));
          e.setOption({
            series: [{
              cursor: "default",
              hoverAnimation: !1,
              type: "pie",
              radius: ["80%", "100%"],
              avoidLabelOverlap: !1,
              label: {
                show: !0,
                position: "center",
                fontSize: "12px",
                formatter: "".concat(this.datas.active, "  /  ").concat(t),
                color: "#333333"
              },
              labelLine: {
                show: !1
              },
              data: [{
                value: this.datas.active,
                name: "",
                itemStyle: {
                  normal: {
                    color: this.rollColor
                  },
                  emphasis: {
                    color: this.rollColor
                  }
                }
              }, {
                value: this.otherNum,
                name: "",
                itemStyle: {
                  normal: {
                    color: "#f3f3f3"
                  },
                  emphasis: {
                    color: "#f3f3f3"
                  }
                }
              }]
            }]
          });
        }
      },
      mounted: function () {
        this.drawLine();
      }
    },
    _ = f,
    g = (n("4ffb"), n("2877")),
    v = Object(g["a"])(_, m, p, !1, null, "c27e5de2", null),
    h = v.exports,
    b = {
      data: function () {
        return {
          currentDomain: window.location.protocol + "//" + window.location.host.replace("8888", "9999") + "/clientarea",
          personInfo: {
            summary: {},
            customfields: [],
            plugins_oauth: []
          },
          accounts_count: void 0,
          sms_countryOptions: [],
          cwBackBg: {
            totalIn: !0,
            totalOut: !1,
            noPay: !1,
            upcomingPro: !1,
            alredyPro: !1,
            balance: !1,
            Credit: !1
          },
          sale_idOptions: [],
          client_groupsOptions: [],
          client_statusOptions: [],
          customerForm: {
            password: "",
            sale_id: void 0,
            initiative_renew: 0
          },
          labelWidth: window.document.body.clientWidth > 768 ? "130px" : null,
          customerFormRules: {
            username: [{
              required: !0,
              message: this.$lang.enter_customer_name,
              trigger: "blur"
            }],
            password: [{
              required: !1,
              message: this.$lang.enter_password,
              trigger: "blur"
            }],
            email: [{
              required: !1,
              message: this.$lang.enter_email,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            postcode: [{
              required: !1,
              pattern: /^[0-9]{3,10}$/,
              message: this.$lang.enter_postcode,
              trigger: "blur"
            }],
            phonenumber: [{
              required: !1,
              message: this.$lang.enter_phone,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }]
          },
          productUseNum: 0,
          productTotalNum: 0,
          unpaid: {
            total: void 0,
            num: void 0
          },
          statusSwitch: void 0,
          duliServerData: {
            color: "#316eea",
            title: this.$lang.standalone_server,
            useNum: 5,
            totalNum: 7
          },
          otherServerData: {
            color: "#7dd43c",
            title: this.$lang.other_server,
            useNum: 5,
            totalNum: 6
          },
          virtualServerData: {
            color: "#8950fc",
            title: this.$lang.virtual_host,
            useNum: 5,
            totalNum: 6
          },
          cubeCloudData: {
            color: "#ffa800",
            title: this.$lang.cube_cloud,
            useNum: 5,
            totalNum: 5
          },
          personInfoInput: {
            companyName: {
              icon: !1,
              input: !1,
              text: this.$lang.shun_dai_firm
            },
            businessLicense: {
              icon: !1,
              input: !1,
              text: this.$lang.tel_phone1
            },
            submitPeopleName: {
              icon: !1,
              input: !1,
              text: this.$lang.username
            },
            cardNumber: {
              icon: !1,
              input: !1,
              text: this.$lang.codeid1
            },
            companyCopyName: {
              icon: !1,
              input: !1,
              text: this.$lang.shun_dai_firm
            },
            QQ: {
              icon: !1,
              input: !1,
              text: this.$lang.codeid2
            },
            phone: {
              icon: !1,
              input: !1,
              text: this.$lang.tel_phone2
            },
            email: {
              icon: !1,
              input: !1,
              text: this.$lang.emailcode
            },
            status: {
              value: !0
            },
            group: {
              icon: !1,
              input: !1,
              text: this.$lang.vip
            },
            sale: {
              icon: !1,
              input: !1,
              text: this.$lang.saleA
            },
            createTime: {
              icon: !1,
              input: !1,
              text: this.$lang.create_time1
            },
            gitterTime: {
              icon: !1,
              input: !1,
              text: this.$lang.gitter_time
            },
            lastLoginTime: {
              icon: !1,
              input: !1,
              text: this.$lang.lastlogintime
            },
            lastLoginIp: {
              icon: !1,
              input: !1,
              text: this.$lang.lastLoginIp
            }
          },
          isShowCompanySureSelect: !1,
          companySure: void 0,
          companySureOptions: [{
            id: 1,
            name: this.$lang.certified
          }, {
            id: 2,
            name: this.$lang.not_pass
          }],
          id: this.$route.query.id,
          summary: {},
          invoices: {},
          intotal: "",
          outtotal: "",
          income: "",
          credit: "",
          host_server: {},
          other_info: {},
          ticket: {},
          hosts: [],
          certificationInfo: {},
          hasCertificationInfo: !1,
          dialogVisible: !1,
          rechargeAmount: 0,
          statusClassName: null,
          basicStatusname: void 0,
          activePopover: null,
          editNotes: !1,
          creditLimitData: "",
          clApiStatus: 200
        };
      },
      filters: {
        statusFilter: function (t) {
          switch (t) {
            case 1:
              return "已认证";
            case 2:
              return "未通过";
            case 3:
              return "待审核";
            case 4:
              return "已提交资料";
          }
        }
      },
      components: {
        Echarts: h
      },
      computed: {
        statusName: function () {
          var t;
          if (this.hasCertificationInfo && 0 !== this.certificationInfo.status && 1 === this.certificationInfo.type) t = this.$lang.personal;else if (this.hasCertificationInfo && 0 !== this.certificationInfo.status && 1 !== this.certificationInfo.type) t = this.$lang.enterprise;else {
            if (this.hasCertificationInfo && 0 === this.certificationInfo.status) return this.statusClassName = "nosure", this.$lang.unverified;
            if (4 === this.certificationInfo.status || 3 === this.certificationInfo.status) return this.$lang.submitted_information;
          }
          return this.basicStatusname = t, 2 === this.certificationInfo.status ? (this.statusClassName = "noPass", t + this.$lang.not_pass) : 1 === this.certificationInfo.status ? (this.statusClassName = "sure", t + this.$lang.certification) : 4 === this.certificationInfo.status || 3 === this.certificationInfo.status ? (this.statusClassName = "sumbit", t + this.$lang.submitted_information) : null;
        }
      },
      methods: {
        toAddRecords: function () {
          this.$router.push({
            path: "/add-records",
            query: {
              uid: this.$route.query.id
            }
          });
        },
        goOrderView: function () {
          this.$router.push({
            path: "/order-list",
            query: {
              uid: this.$route.query.id,
              username: this.summary.username
            }
          });
        },
        formatDate: function (t) {
          if ("undefined" === typeof t) return "";
          var e = new Date(parseInt(t)),
            n = e.getFullYear(),
            i = e.getMonth() + 1;
          i = i < 10 ? "0" + i : i;
          var s = e.getDate();
          return s = s < 10 ? "0" + s : s, n + "-" + i + "-" + s;
        },
        creditLimit: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["c"])(t.id);
                case 2:
                  n = e.sent, i = n.data, t.clApiStatus = i.status, i.user.this_month_bill && (i.user.this_month_bill.due_time = t.formatDate(1e3 * i.user.this_month_bill.due_time), i.user.this_month_bill.create_time = t.formatDate(1e3 * i.user.this_month_bill.create_time)), t.creditLimitData = i.user;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        notesChangeSubmit: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.editNotes = !1, e.next = 3, Object(l["y"])({
                    uid: t.id,
                    notes: t.personInfo.summary.notes
                  });
                case 3:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : t.editNotes = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        goAddOrder: function () {
          var t = {
            name: this.summary.username,
            uid: this.$route.query.id
          };
          this.$store.commit("setAddOrderInfo", t), this.$router.push({
            path: "/add-order",
            query: {
              uid: this.$route.query.id,
              username: this.summary.username
            }
          });
        },
        getMsgData: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i, s, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["s"])(t.id);
                case 2:
                  for (s in n = e.sent, i = n.data, t.currencyOptions = i.currencies, t.gatewayOptions = i.gateway, t.client_groupsOptions = i.client_groups, t.client_statusOptions = i.client_status, t.languageOptins = [], i.language) a = {
                    value: s,
                    label: i.language[s]
                  }, t.languageOptins.push(a);
                  "" === i.profile.language && (i.profile.language = t.languageOptins.length ? t.languageOptins[0].value : ""), t.countryOptions = i.country, t.sms_countryOptions = i.sms_country, t.selectedOptions = [i.profile.province, i.profile.city, i.profile.region], t.customerForm = i.profile, t.customerForm.client_id = t.id, t.customerForm.phone_code = Number(t.customerForm.phone_code), t.customerForm.defaultgateway = i.profile.defaultgateway, t.customerForm.status = Number(t.customerForm.status), t.customList = i.custom, t.customForm = t.getCustomData(i.custom_value), t.imageUrl = i.profile.avatar, t.sale_idOptions = i.sale;
                case 23:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getCustomData: function (t) {
          if (t === []) return {};
          var e = {};
          return t.forEach(function (t) {
            e[t.id] = t.value;
          }), e;
        },
        changeSwitchStatus: function (t) {
          this.statusSwitch = t, this.editUserData();
        },
        CompanySureEnter: function () {
          this.isShowCompanySureSelect = !0;
        },
        editUserData: function (t) {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var i, s, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  n.t0 = t, n.next = "company_name" === n.t0 ? 3 : "company_organ_code" === n.t0 ? 5 : "name" === n.t0 ? 7 : "idcard" === n.t0 ? 9 : "companyname" === n.t0 ? 11 : "qq" === n.t0 ? 13 : "phone" === n.t0 ? 15 : "email" === n.t0 ? 17 : "groupid" === n.t0 ? 19 : "sale_id" === n.t0 ? 21 : "createTime" === n.t0 ? 23 : "register_time" === n.t0 ? 25 : 27;
                  break;
                case 3:
                  return e.personInfoInput.companyName.input = !1, n.abrupt("break", 28);
                case 5:
                  return e.personInfoInput.businessLicense.input = !1, n.abrupt("break", 28);
                case 7:
                  return e.personInfoInput.submitPeopleName.input = !1, n.abrupt("break", 28);
                case 9:
                  return e.personInfoInput.cardNumber.input = !1, n.abrupt("break", 28);
                case 11:
                  return e.personInfoInput.companyCopyName.input = !1, n.abrupt("break", 28);
                case 13:
                  return e.personInfoInput.QQ.input = !1, n.abrupt("break", 28);
                case 15:
                  return e.personInfoInput.phone.input = !1, n.abrupt("break", 28);
                case 17:
                  return e.personInfoInput.email.input = !1, n.abrupt("break", 28);
                case 19:
                  return e.personInfoInput.group.input = !1, n.abrupt("break", 28);
                case 21:
                  return e.personInfoInput.sale.input = !1, n.abrupt("break", 28);
                case 23:
                  return e.personInfoInput.createTime.input = !1, n.abrupt("break", 28);
                case 25:
                  return e.personInfoInput.gitterTime.input = !1, n.abrupt("break", 28);
                case 27:
                  return n.abrupt("break", 28);
                case 28:
                  return i = {
                    qq: e.summary.qq,
                    companyname: e.summary.companyname,
                    status: !0 === e.statusSwitch ? 1 : 0,
                    username: e.certificationInfo.name,
                    client_id: Number(e.id),
                    phonenumber: e.summary.phonenumber,
                    email: e.summary.email,
                    groupid: e.customerForm.groupid,
                    sale_id: e.customerForm.sale_id
                  }, n.next = 31, Object(l["n"])(i);
                case 31:
                  if (s = n.sent, a = s.data, 404 === a.status && (e.$message.error(a.msg), e.$router.push("/customer-list")), 200 === a.status) {
                    n.next = 36;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 36:
                  200 === a.status ? e.$message({
                    message: e.$lang.update_success,
                    type: "success"
                  }) : e.$message({
                    message: a.msg,
                    type: "error"
                  });
                case 37:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i, s, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["t"])(t.id);
                case 2:
                  if (n = e.sent, i = n.data, 404 === i.status && (t.$message.error(i.msg), t.$router.push("/customer-list")), 200 === i.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  for (s in t.personInfo = i, t.summary = i.summary, t.accounts_count = i.accounts_count, i.invoices) "draft" !== s && "overdue" !== s && "collections" !== s && (t.invoices[s] = i.invoices[s]);
                  for (a in t.unpaid = t.invoices.unpaid, t.intotal = i.intotal, t.outtotal = i.outtotal, t.income = i.income, t.credit = i.credit, t.host_server = i.host_server, t.host_server) "ticket" !== a && (t.productUseNum = t.host_server[a].active + t.productUseNum, t.productTotalNum = Number(t.host_server[a].total.substr(4)) + t.productTotalNum, t.host_server[a].ratio = "".concat(t.productUseNum / t.productTotalNum * 100, "%"), 0 === t.host_server[a].active && (t.host_server[a].ratio = "0%"));
                  t.other_info = i.other_info, t.ticket = i.ticket, t.other_info.status === t.$lang.normal ? t.statusSwitch = !0 : t.statusSwitch = !1, t.hosts = i.hosts ? i.hosts.reverse() : i.hosts, t.$store.dispatch("addcustomerInfo", i.summary);
                case 23:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getJwt: function (t) {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var i, s, a, r, c, u;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return i = window.open("", "_blank"), n.next = 3, Object(l["w"])(e.id);
                case 3:
                  s = n.sent, a = s.data, 200 !== a.status ? e.$message.error(a.msg) : (r = 7200, c = new Date(1 * new Date() + 1e3 * r), o.a.set("OrfLcI2IqQItv0vS", a.jwt, {
                    expires: c,
                    path: "/"
                  }), localStorage.setItem("OrfLcI2IqQItv0vS", a.jwt), t && 0 === t.button && (u = "/clientarea", i.location = u));
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        rightHandleClick: function (t) {
          t && 2 === t.button && this.getJwt();
        },
        getCommon: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(d["b"])();
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : localStorage.setItem("common", JSON.stringify(i.data));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        personDetail: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["z"])(t.$route.query.id);
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? (t.$message.error(i.msg), t.hasCertificationInfo = !1) : (t.certificationInfo = i.certifi_message, t.certificationInfo && t.certificationInfo.status && (t.activePopover = t.certificationInfo.status), t.hasCertificationInfo = !0, 2 === t.certificationInfo.status ? t.companySure = 2 : 1 === t.certificationInfo.status ? t.companySure = 1 : 4 === t.certificationInfo.status && (t.companySure = 4));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addBillHandleClick: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])({
                    uid: t.id
                  });
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), setTimeout(function () {
                    t.$router.push({
                      path: "/bill-detail",
                      query: {
                        id: i.invoice_id,
                        uid: t.id
                      }
                    });
                  }, 500));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatBillHandleClick: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["b"])({
                    uid: Number(t.id),
                    amount: t.rechargeAmount
                  });
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.dialogVisible = !1, t.$router.push({
                    path: "/customer-view/bill",
                    query: {
                      id: t.id
                    }
                  }));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toBalance: function () {
          var t = this.$baseUrl + "/#/balance-details1?id=" + this.id;
          window.open(t, "balance", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=yes, status=no");
        },
        goToProduct: function (t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: t
            }
          });
        },
        closeCustomer: function (t) {
          var e = this;
          !0 === t ? this.$confirm(this.$lang.open_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function t() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    type: "open"
                  }, t.next = 3, Object(l["i"])(Number(e.id), n);
                case 3:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  e.$message({
                    type: "success",
                    message: e.$lang.open_success
                  }), e.statusSwitch = !0;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {
            e.$message({
              type: "info",
              message: e.$lang.cancel_operation
            });
          }) : this.$confirm(this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function t() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    type: "close"
                  }, t.next = 3, Object(l["i"])(Number(e.id), n);
                case 3:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  e.$message({
                    type: "success",
                    message: e.$lang.close_success
                  }), e.statusSwitch = !1;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {
            e.$message({
              type: "info",
              message: e.$lang.cancel_operation
            });
          });
        },
        deleteCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["m"])(t.id);
                case 2:
                  if (n = e.sent, i = n.data, 200 === i.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), t.$router.push({
                    name: "customerList"
                  });
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.cancel_operation
            });
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass,
            n = "".concat(this.$lang.is_change_state, ":").concat(e);
          this.$confirm(n, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(u["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail(), setTimeout(function () {
                t.isShowCompanySureSelect = !1;
              }, 500));
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.creditLimit(), this.getData(), this.personDetail();
      }
    },
    w = b,
    y = (n("06444"), Object(g["a"])(w, i, s, !1, null, "1e1dde92", null));
  e["default"] = y.exports;
}
</script>

<style scoped data-scope="data-v-c27e5de2">
.echartsWrap {
  width: 60px;
  height: 60px;
}
.echartsWrap .myChart {
  width: 100%;
  height: 100%;
}
</style>

<style scoped data-scope="data-v-1e1dde92">
.oauth_wrapper {
  margin-left: 10px;
  margin-right: 20px;
  border-bottom: 1px solid #f3f3f3;
  padding-bottom: 20px;
  padding-top: 20px;
  padding-left: 16px;
}
.oauth_title {
  font-size: 12px;
  color: #333;
  margin-bottom: 10px;
}
.oauth_item {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
}
.oauth_item:not(:last-child) {
  margin-right: 20px;
}
.oauth_img {
  width: 32px;
}
.customerabstract::v-deep .el-popover,::v-deep .yz-popover {
  padding: 0 !important;
}
.el-popover-wrapper .el-popover-item {
  text-align: center;
  cursor: pointer;
  height: 31px;
  line-height: 31px;
  color: #999;
}
.el-popover-wrapper .el-popover-item:hover {
  color: #316eea;
  background: #edf0f5;
}
@media only screen and (min-width:992px) and (max-width:1500px) {
  .customerabstract_card_header_title {
    max-width: 140px;
  }
  .el-yz-left {
    width: 29.16667%;
  }
  .el-yz-right {
    width: 70.76667%;
  }
}
@media only screen and (max-width:800px) {
  .customerabstract_card_info .card_info_item_title {
    margin-bottom: 5px;
  }
  .customerabstract_card_info .card_info_item {
    margin-bottom: 20px;
  }
  .order-wrapper {
    margin-top: 20px;
  }
  .productService-wrapper {
    padding-left: 0 !important;
  }
  .customerperson_form .card_info_item_content {
    padding-left: 28px;
  }
  .customerabstract_view {
    padding-left: 0 !important;
  }
  .productService-echart {
    margin-bottom: 20px;
  }
  .cw-wrapper {
    margin-top: 30px;
  }
  .cw-wrapper .cw-header {
    display: block;
  }
}
@media only screen and (min-width:992px) {
  .el-row .el-col .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-bottom: 2px solid #f3f3f3;
    border-right: 2px solid #fff;
  }
  .el-row .el-col:nth-child(odd) .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-bottom: 2px solid #f3f3f3;
    border-right: 2px solid #f3f3f3;
  }
  .el-row .el-col:nth-child(7) .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-top: 2px solid #f3f3f3;
    border-right: 2px solid #f3f3f3;
    border-bottom: 0 !important;
  }
}
@media only screen and (min-width:1200px) {
  .el-col-lg-5 {
    width: 20%;
  }
  .el-row .el-col:nth-child(3n+1) .cw-content-item,.el-row .el-col:nth-child(3n+2) .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-bottom: 2px solid #f3f3f3;
    border-right: 2px solid #f3f3f3;
  }
  .el-row .el-col:nth-child(3n+3) .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-bottom: 2px solid #f3f3f3;
    border-right: 2px solid #fff;
  }
  .el-row .el-col:nth-child(4) .cw-content-item,.el-row .el-col:nth-child(5) .cw-content-item,.el-row .el-col:nth-child(6) .cw-content-item {
    -webkit-box-sizing: border-box;
    box-sizing: border-box;
    border-bottom: 2px solid #fff;
  }
}
@media only screen and (min-width:992px) {
  .card_info_item .el-row {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-align: center;
    -ms-flex-align: center;
    align-items: center;
  }
}
@media screen and (max-width:768px) {
  .second {
    padding-bottom: 0 !important;
  }
}
::v-deep .el-input .el-input__inner {
  width: 100%;
  height: 32px;
  font-size: 14px !important;
}
::v-deep .el-input__icon {
  line-height: 32px;
  cursor: pointer;
}
.customerabstract .customerabstract_view {
  padding-left: 10px;
  padding-top: 10px;
}
.customerabstract .customerabstract_view .customerabstract_card {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding-left: 28px;
  padding-right: 20px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_title {
  max-width: 174px;
  font-size: 18px;
  font-weight: 700;
  margin-right: 10px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_status {
  border-radius: 4px;
  padding: 0 8px;
  font-size: 12px;
  color: #fff;
  line-height: 21px;
  cursor: pointer;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_status.sure {
  background-color: #67c23a;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_status.nosure {
  background-color: #ccc;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_status.noPass {
  background-color: #ffa800;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .customerabstract_card_header_status.sumbit {
  background-color: #316eea;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_header .icon {
  width: 15px;
  height: 16px;
  color: #316eea;
  cursor: pointer;
  margin-left: auto;
}
.customerabstract .customerabstract_view .customerabstract_card .companySure {
  margin-top: 28px;
  padding: 0 10px;
}
.customerabstract .customerabstract_view .customerabstract_card .companySure .companySure-noramal {
  font-size: 14px;
  padding-left: 16px;
}
.customerabstract .customerabstract_view .customerabstract_card .companySure::v-deep .el-input .el-input__inner {
  height: 32px;
  font-size: 14px !important;
}
.customerabstract .customerabstract_view .customerabstract_card .companySure::v-deep .el-input__icon {
  line-height: 32px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form::v-deep .el-form-item .el-form-item__content {
  min-height: 30px;
  line-height: 30px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form::v-deep .el-form-item .el-form-item__content .el-input {
  width: 100% !important;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form::v-deep .el-input-group__prepend {
  width: 100px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 0 15px 0 20px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form::v-deep .el-form-item__label {
  text-align: left;
  padding-left: 28px;
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 3px;
  color: #999;
  line-height: 30px;
  height: 30px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .lastLoginTime::v-deep .el-form-item__label {
  letter-spacing: 1px !important;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .card_info_item .card_info_item_content {
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 0;
  color: #333;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .card_info_item .card_info_item_content .el-input {
  width: 100% !important;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .card_info_item .card_info_item_content::v-deep .el-input__icon:hover {
  color: #67c23a;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .card_info_item .card_info_item_content::v-deep .el-select {
  width: 100% !important;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .icon {
  width: 14px;
  height: 14px;
  color: #316eea;
  cursor: pointer;
}
.customerabstract .customerabstract_view .customerabstract_card .customerperson_form .form-line {
  width: 100%;
  height: 1px;
  background: #f3f3f3;
  margin-bottom: 25px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info {
  margin-left: 10px;
  margin-right: 20px;
  border-bottom: 1px solid #f3f3f3;
  padding-bottom: 25px;
  padding-top: 25px;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item {
  min-height: 24px;
  padding-left: 16px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_title {
  font-size: 12px;
  font-weight: 400;
  font-stretch: normal;
  color: #999;
  width: 6em;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_title .item_title_font,.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_title .yz-w4,.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_title .yz-w5,.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_title .yz-w6 {
  letter-spacing: 0;
  text-align: right;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_content {
  font-size: 12px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 0;
  color: #333;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .card_info_item_content::v-deep .el-input__icon:hover {
  color: #67c23a;
}
.customerabstract .customerabstract_view .customerabstract_card .customerabstract_card_info .card_info_item .el-row .icon {
  color: #316eea;
  cursor: pointer;
}
.customerabstract .customerabstract_view .loginButton-wrapper {
  margin-top: 20px;
}
.customerabstract .customerabstract_view .loginButton-wrapper::v-deep .el-button--primary {
  line-height: 0 !important;
  width: 100px;
  height: 36px;
  background-color: #316eea;
  border-color: #316eea;
}
.customerabstract .cw-wrapper {
  margin-bottom: 20px;
}
.customerabstract .cw-wrapper .cw-header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.customerabstract .cw-wrapper .cw-header .cw-header-title {
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #333;
}
.customerabstract .cw-wrapper .cw-header .cw-header-button-wrapper {
  margin-left: auto;
}
.customerabstract .cw-wrapper .cw-header .cw-header-button-wrapper::v-deep .el-button--primary {
  font-size: 12px;
  background-color: #316eea;
  line-height: 0;
  height: 30px;
  border-color: #316eea;
}
.customerabstract .cw-wrapper .cw-content-wrapper {
  margin-top: 10px;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  padding: 18px 10px 19px 32px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  min-height: 126px;
  height: 100%;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item::v-deep .el-button.is-round {
  border-radius: 20px;
  padding: 7px 9px;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item.active {
  background: #316eea;
  border-radius: 4px;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item.active .item-money-wrapper,.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item.active .item-num,.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item.active .item-title {
  color: #fff;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item .el-button--danger {
  color: #fff;
  border-color: #ffe2e5;
  background-color: #ffe2e5;
  color: #f64e60;
  border-radius: 18px;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item .item-title {
  font-size: 14px;
  letter-spacing: 1px;
  color: #666;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item .item-money-wrapper {
  margin-top: 14px;
  margin-bottom: 14px;
  font-family: SourceHanSansCN-Heavy;
  font-size: 24px;
  letter-spacing: 1px;
  color: #333;
  font-weight: 700;
}
.customerabstract .cw-wrapper .cw-content-wrapper .cw-content-item .item-num {
  font-size: 12px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #666;
}
.customerabstract .order-wrapper .order-wrapper-title {
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #333;
  margin-bottom: 30px;
}
.customerabstract .order-wrapper .order-content-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  margin-bottom: 15px;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper {
  width: 45px;
  height: 45px;
  border-radius: 10px;
  margin-right: 25px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper.order {
  background: #316eea;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper.closed {
  background: #ccc;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper.message {
  background: #7dd43c;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper.warn {
  background: #ffa800;
}
.customerabstract .order-wrapper .order-content-item .item-img-wrapper img {
  width: 31px;
}
.customerabstract .order-wrapper .order-content-item .item-content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-title {
  font-size: 12px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #333;
  margin-bottom: 1px;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-num {
  font-family: SourceHanSansCN-Heavy;
  font-size: 24px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-num.order {
  color: #316eea;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-num.closed {
  color: #ccc;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-num.message {
  color: #7dd43c;
}
.customerabstract .order-wrapper .order-content-item .item-content .item-content-num.warn {
  color: #ffa800;
}
.customerabstract .productService-wrapper .productService-header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  margin-bottom: 30px;
}
.customerabstract .productService-wrapper .productService-header .productService-header-title {
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #333;
}
.customerabstract .productService-wrapper .productService-header .productService-header-button {
  margin-left: auto;
}
.customerabstract .productService-wrapper .productService-header .productService-header-button::v-deep .el-button--primary {
  height: 30px;
  font-size: 12px;
  line-height: 0;
  background-color: #316eea;
  border-color: #316eea;
}
.customerabstract .productService-wrapper .productService-echart-wrapper .productService-echart {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  margin-bottom: 10px;
}
.customerabstract .productService-wrapper .productService-echart-wrapper .productService-echart .echart-wrapper {
  width: 60px;
  height: 60px;
}
.customerabstract .productService-wrapper .productService-echart-wrapper .productService-echart .productService-content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  margin-left: 16px;
}
.customerabstract .productService-wrapper .productService-echart-wrapper .productService-echart .productService-content .productService-content-text {
  font-size: 14px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
  color: #333;
  margin-bottom: 6px;
}
.customerabstract .productService-wrapper .productService-echart-wrapper .productService-echart .productService-content .productService-content-status {
  font-size: 12px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 0;
  color: #999;
}
.customerabstract .productService-wrapper .productService-line-wrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  height: 6px;
  margin-top: 30px;
  background-color: #f3f3f3;
  border-radius: 3px 3px 3px 3px;
}
.customerabstract .productService-wrapper .productService-line-wrapper .line-item-wrapper .line-item {
  height: 100%;
}
.customerabstract .productService-wrapper .productService-line-wrapper .line-item-wrapper:first-child .line-item {
  border-radius: 3px 0 0 3px;
}
.customerabstract .productService-wrapper .productService-line-wrapper .line-item-wrapper:last-child .line-item {
  border-radius: 0 3px 3px 0;
}
.customerabstract .productService-wrapper .line-info {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  color: #999;
  margin-top: 10px;
}
.customerabstract .productService-wrapper .line-info .info-num {
  font-size: 24px;
  font-weight: 400;
  font-stretch: normal;
  letter-spacing: 1px;
}
.customerabstract .productService-wrapper .line-info .info-text {
  margin-left: auto;
  font-size: 14px;
}
</style>
