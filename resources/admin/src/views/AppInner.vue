<template>
<div class="box">
  <div class="app_info_box clearfix" id="Top">
    <div class="info_box_left fl mr-30">
      <div class="box_left_appinfo mb-20" :class='{   "pt-100": pageLoading }'>
        <Loading v-if="pageLoading"></Loading>
        <div v-if="!pageLoading" class="left_appinfo_top mb-40 clearfix">
          <div class="appinfo_top_img fl mr-40">
            <el-image class="w-100 h-100 flexc" :src="appDetail.product.icon[0]" fit="contain">
              <div class="fz-12 color-999" style="color: #999" slot="placeholder">加载中...</div>
              <div class="fz-12 color-999" style="color: #999" slot="error">加载中...</div>
            </el-image>
          </div>
          <div v-if="appDetail.product.app_type" class="appinfo_top_base fl">
            <div>
              <div class="top_base_title mb-30">{{ appDetail.product.name }}</div>
              <div class="mb-20 color-999 fz-12 cursor-pointer" :class="{   top_base_collect: appDetail.product.in_favorite }" @click="toggleFavorite">
                <span class="iconfont icon-aixin" style="font-size: 12px"></span>
                <span class="fz-12">+收藏</span>
              </div>
              <div class="top_base_author mb-30 fz-12">{{ appDetail.developer.name }}&#32;{{ _f("appTypeFilter")(appDetail.product.app_type) }}</div>
              <div v-if="0 === appDetail.product.status" class="top_base_price">
                <span v-if='"onetime" === appDetail.product.pay_type' class="base_price_num mr-10">{{ appDetail.currency.prefix }}&#32;{{ appDetail.product.pricing.onetime }}</span>
                <span v-if='"recurring" === appDetail.product.pay_type' class="base_price_num mr-10">&#32;{{ appDetail.currency.prefix }}&#32;<span v-if="appDetail.product.pricing.annually">{{ appDetail.product.pricing.annually }}</span><span v-else>{{ appDetail.product.pricing.monthly }}</span></span>
                <span class="base_price_cycle fz-12 color-999">
                  <span v-if='"free" === appDetail.product.pay_type'>{{ appDetail.product.pay_type_zh }}</span>
                  <span v-if='"onetime" === appDetail.product.pay_type'>{{ appDetail.product.pay_type_zh }}</span>
                  <span v-if='"recurring" === appDetail.product.pay_type'>{{ appDetail.product.pricing.annually ? "年付" : "月付" }}</span>
                </span>
              </div>
            </div>
          </div>
          <div class="appinfo_top_buynow fr">
            <div class="appinfo_top_rate">
              <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="appDetail.product.app_score"></el-rate>
              <span class="fz-12 color-999">{{ appDetail.product.evaluation.length }}个评分</span>
            </div>
            <div class="appinfo_top_btn">
              <el-button v-if="0 === appDetail.product.status" size="small" type="primary" @click="goBuy">立即购买 </el-button>
              <el-button v-if="1 === appDetail.product.status" size="small" type="success" :loading="installLoading" @click="installApp">立即安装 </el-button>
              <el-button v-if="2 === appDetail.product.status || 3 === appDetail.product.status" size="small" type="default" :loading="uniLoading" @click="uniApp">卸载</el-button>
              <el-button v-if="3 === appDetail.product.status" size="small" type="danger" :loading="updateLoading" @click="update">更新 </el-button>
            </div>
          </div>
        </div>
        <div v-if="!pageLoading" class="left_appinfo_bottom">
          <el-tabs v-model="activeName">
            <el-tab-pane label="详情" name="detail">
              <div class="appinfo_bottom_detail">
                <div v-if="appDetail.product.app_images.length" class="bottom_detail_carousel mt-10 mb-10">
                  <el-carousel :interval="4e4" type="card" :height='clientWidth &gt; 768 ? "200px" : "120px"' indicator-position="none">
                    <el-carousel-item v-for="(e, s) in appDetail.product.app_images" :key='s + "appimages"'>
                      <el-image class="w-100 h-100" :src="e" fit="contain">
                        <div class="fz-12 color-999" style="color: #999" slot="placeholder">加载中...</div>
                        <div class="fz-12 color-999" style="color: #999" slot="error">加载中...</div>
                      </el-image>
                    </el-carousel-item>
                  </el-carousel>
                </div>
                <div class="bottom_detail_desc">
                  <div class="fz-12 color-333" :class="{   detail_desc_textall: showMoreDetail,   detail_desc_text: !showMoreDetail }">
                    <pre v-html="$safeHtml(appDetail.product.description)"></pre>
                  </div>
                  <div v-if="appDetail.product.description" class="detail_desc_more">
                    <span class="cursor-pointer" @click="showMoreDetail = !showMoreDetail">{{ showMoreDetail ? "收起" : "阅读更多内容" }}</span>
                  </div>
                </div>
              </div>
            </el-tab-pane>
            <el-tab-pane label="使用说明" name="instruction">
              <pre v-html="$safeHtml(appDetail.product.instruction)"></pre>
            </el-tab-pane>
            <el-tab-pane label="版本说明" name="version_description">
              <pre v-html="$safeHtml(appDetail.product.version_description)"></pre>
            </el-tab-pane>
            <el-tab-pane label="评价" name="comment">
              <div class="appinfo_bottom_comment">
                <el-select class="mr-10" style="width: 100px" size="mini" @change="getCommentList" v-model="search.orderby">
                  <el-option value="score" label="评分"></el-option>
                  <el-option value="create_time" label="最新"></el-option>
                </el-select>
                <el-select style="width: 100px" size="mini" @change="getCommentList" v-model="search.score">
                  <el-option value="" label="所有评分"></el-option>
                  <el-option value="5" label="5星"></el-option>
                  <el-option value="4" label="4星"></el-option>
                  <el-option value="3" label="3星"></el-option>
                  <el-option value="2" label="2星"></el-option>
                  <el-option value="1" label="1星"></el-option>
                </el-select>
              </div>
              <div class="mt-20 mb-20 fz-16">用户评论</div>
              <div class="comment_all_list mt-10">
                <div v-for="(commentItem, s) in tabCommentList" :key='s + "comment"' class="all_list_item mb-10">
                  <div class="list_item_title mb-20 flex-between">
                    <div class="item_title_userbox clearfix">
                      <div class="title_userbox_img fl mr-20 flexc" :style="{   background: commentItem.avatarColor }">&#32;{{ commentItem.username.charAt(0).toUpperCase() }}</div>
                      <div class="title_userbox_user fl">
                        <div class="userbox_user_name fz-14">{{ commentItem.username }}</div>
                        <div class="userbox_user_rate">
                          <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="commentItem.score"></el-rate>
                        </div>
                      </div>
                    </div>
                    <div class="item_title_opt">
                      <span class="iconfont icon-dianzan cursor-pointer" :class="{   is_like: commentItem.is_like }" @click='commentLikeToggle(commentItem, "tab")'></span>
                    </div>
                  </div>
                  <div class="list_item_content mb-20 fz-12 lh-18">{{ commentItem.content }}</div>
                  <div v-if="commentItem.reply.length" class="list_item_reply" :class='{   list_item_replyOpen: "1" === commentItem.showMoreReply }'>
                    <el-collapse accordion="" v-model="commentItem.showMoreReply">
                      <el-collapse-item title="" name="1">
                        <div v-if='"1" !== commentItem.showMoreReply' slot="title">&#32;{{ commentItem.reply.length }}条回复&gt;&gt;</div>
                        <div v-for="(e, s) in commentItem.reply" :key='s + "replyIndex"' class="item_reply_item">
                          <div class="reply_item_title flex-between">
                            <div class="item_title_userbox clearfix">
                              <div class="title_userbox_img fl mr-20 flexc" :style="{   background: e.avatarColor }">&#32;{{ e.username.charAt(0).toUpperCase() }}</div>
                              <div class="title_userbox_user fl flexc-v">
                                <div class="userbox_user_name mr-10">{{ e.username }}</div>
                                <div class="userbox_user_time">&#32;{{ $moment(1e3 * e.create_time).format("YYYY-MM-DD HH:mm") }}</div>
                              </div>
                            </div>
                            <div class="item_title_opt"></div>
                          </div>
                          <div class="reply_item_content mt-10 mb-10">{{ e.content }}</div>
                        </div>
                        <div v-if='"1" === commentItem.showMoreReply' class="cursor-pointer" style="color: #2f54ea" @click='commentItem.showMoreReply = "-1"'>收起&lt;&lt;</div>
                      </el-collapse-item>
                    </el-collapse>
                  </div>
                </div>
              </div>
            </el-tab-pane>
          </el-tabs>
        </div>
      </div>
      <div class="box_left_comment mb-20">
        <div class="left_comment_mine">
          <div class="comment_mine_title flex-between mb-20">
            <div>我的评论及评分</div>
            <div class="flexc-v">
              <el-button v-if="0 !== appDetail.product.status" size="small" type="primary" @click="commentDialogVis = true">{{ appDetail.product.my_evaluation.username ? "追加评论" : "发布评论" }}&#32;</el-button>
            </div>
          </div>
          <div v-if="appDetail.product.my_evaluation.username" class="comment_all_list mt-10">
            <div class="all_list_item mb-10">
              <div class="list_item_title mb-20 flex-between">
                <div class="item_title_userbox clearfix">
                  <div class="title_userbox_img fl mr-20 flexc" :style="{   background: appDetail.product.my_evaluation.avatarColor }">&#32;{{ appDetail.product.my_evaluation.username.charAt(0).toUpperCase() }}</div>
                  <div class="title_userbox_user fl">
                    <div class="userbox_user_name fz-14">{{ appDetail.product.my_evaluation.username }}</div>
                    <div class="userbox_user_rate">
                      <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="appDetail.product.my_evaluation.score"></el-rate>
                    </div>
                  </div>
                </div>
                <div class="item_title_opt">
                  <span class="iconfont icon-dianzan cursor-pointer" :class="{   is_like: appDetail.product.my_evaluation.is_like }" @click="commentLikeToggle(appDetail.product.my_evaluation)"></span>
                  <span class="iconfont icon-shanchu cursor-pointer ml-10" @click="deleteMyComment"></span>
                </div>
              </div>
              <div class="list_item_content mb-20 fz-12 lh-18">{{ appDetail.product.my_evaluation.content }}</div>
              <div v-if="appDetail.product.my_evaluation.reply.length" class="list_item_reply" :class='{   list_item_replyOpen: "1" === appDetail.product.my_evaluation.showMoreReply }'>
                <el-collapse accordion="" v-model="appDetail.product.my_evaluation.showMoreReply">
                  <el-collapse-item title="" name="1">
                    <div v-if='"1" !== appDetail.product.my_evaluation.showMoreReply' slot="title">&#32;{{ appDetail.product.my_evaluation.reply.length }}条回复&gt;&gt;</div>
                    <div v-for="(e, s) in appDetail.product.my_evaluation.reply" :key='s + "replyIndex"' class="item_reply_item">
                      <div class="reply_item_title flex-between">
                        <div class="item_title_userbox clearfix">
                          <div class="title_userbox_img fl mr-20 flexc" :style="{   background: e.avatarColor }">&#32;{{ e.username.charAt(0).toUpperCase() }}</div>
                          <div class="title_userbox_user fl flexc-v">
                            <div class="userbox_user_name mr-10">{{ e.username }}</div>
                            <div class="userbox_user_time">&#32;{{ $moment(1e3 * e.create_time).format("YYYY-MM-DD HH:mm") }}</div>
                          </div>
                        </div>
                        <div class="item_title_opt"></div>
                      </div>
                      <div class="reply_item_content mt-10 mb-10">{{ e.content }}</div>
                    </div>
                    <div v-if='"1" === appDetail.product.my_evaluation.showMoreReply' class="cursor-pointer" style="color: #2f54ea" @click='appDetail.product.my_evaluation.showMoreReply = "-1"'>收起&lt;&lt; </div>
                  </el-collapse-item>
                </el-collapse>
              </div>
            </div>
          </div>
        </div>
        <el-divider></el-divider>
        <div class="left_comment_all">
          <div class="comment_all_statistics clearfix">
            <div class="all_statistics_text fl flex-every-v">
              <div class="statistics_text_title fz-16 color-333">评论及评分</div>
              <div class="statistics_text_ratenum fz-24 font-bold">{{ appDetail.product.app_score }}</div>
              <div class="statistics_text_rate">
                <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="appDetail.product.app_score"></el-rate>
              </div>
              <div class="statistics_text_totalcommit fz-12 color-999">共{{ appDetail.product.evaluation_count }}条评论 </div>
            </div>
            <div v-if="appDetail.product.evaluation_count" class="all_statistics_chart fl ml-50">
              <div v-if="appDetail.product.scores.five" class="statistics_chart_item">
                <div class="mr-10 fz-12 color-999">5</div>
                <el-progress class="progress-clear" :percentage="appDetail.product.scores.five / appDetail.product.evaluation_count * 100" color="#ffa000" :show-text="false"></el-progress>
              </div>
              <div v-if="appDetail.product.scores.four" class="statistics_chart_item">
                <div class="mr-10 fz-12 color-999">4</div>
                <el-progress class="progress-clear" :percentage="appDetail.product.scores.four / appDetail.product.evaluation_count * 100" color="#009944" :show-text="false"></el-progress>
              </div>
              <div v-if="appDetail.product.scores.three" class="statistics_chart_item">
                <div class="mr-10 fz-12 color-999">3</div>
                <el-progress class="progress-clear" :percentage="appDetail.product.scores.three / appDetail.product.evaluation_count * 100" color="#2f54ea" :show-text="false"></el-progress>
              </div>
              <div v-if="appDetail.product.scores.two" class="statistics_chart_item">
                <div class="mr-10 fz-12 color-999">2</div>
                <el-progress class="progress-clear" :percentage="appDetail.product.scores.two / appDetail.product.evaluation_count * 100" color="#e64a19" :show-text="false"></el-progress>
              </div>
              <div v-if="appDetail.product.scores.one" class="statistics_chart_item">
                <div class="mr-10 fz-12 color-999">1</div>
                <el-progress class="progress-clear" :percentage="appDetail.product.scores.one / appDetail.product.evaluation_count * 100" color="#333333" :show-text="false"></el-progress>
              </div>
            </div>
          </div>
          <div class="comment_all_list mt-10">
            <div v-for="(commentItem, s) in appDetail.product.evaluation" :key='s + "comment"' class="all_list_item mb-10">
              <div class="list_item_title mb-20 flex-between">
                <div class="item_title_userbox clearfix">
                  <div class="title_userbox_img fl mr-20 flexc" :style="{   background: commentItem.avatarColor }">&#32;{{ commentItem.username.charAt(0).toUpperCase() }}</div>
                  <div class="title_userbox_user fl">
                    <div class="userbox_user_name fz-14">{{ commentItem.username }}</div>
                    <div class="userbox_user_rate">
                      <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="commentItem.score"></el-rate>
                    </div>
                  </div>
                </div>
                <div class="item_title_opt">
                  <span class="iconfont icon-dianzan cursor-pointer" :class="{   is_like: commentItem.is_like }" @click="commentLikeToggle(commentItem)"></span>
                  <span class="el-icon-edit cursor-pointer ml-10 mr-10" @click="replyComment(commentItem)"></span>
                </div>
              </div>
              <div class="list_item_content mb-20 fz-12 lh-18">{{ commentItem.content }}</div>
              <div v-if="commentItem.reply.length" class="list_item_reply" :class='{   list_item_replyOpen: "1" === commentItem.showMoreReply }'>
                <el-collapse accordion="" v-model="commentItem.showMoreReply">
                  <el-collapse-item title="" name="1">
                    <div v-if='"1" !== commentItem.showMoreReply' slot="title">{{ commentItem.reply.length }}条回复&gt;&gt; </div>
                    <div v-for="(e, s) in commentItem.reply" :key='s + "replyIndex"' class="item_reply_item">
                      <div class="reply_item_title flex-between">
                        <div class="item_title_userbox clearfix">
                          <div class="title_userbox_img fl mr-20 flexc" :style="{   background: e.avatarColor }">&#32;{{ e.username.charAt(0).toUpperCase() }}</div>
                          <div class="title_userbox_user fl flexc-v">
                            <div class="userbox_user_name mr-10">{{ e.username }}</div>
                            <div class="userbox_user_time">&#32;{{ $moment(1e3 * e.create_time).format("YYYY-MM-DD HH:mm") }}</div>
                          </div>
                        </div>
                        <div class="item_title_opt"></div>
                      </div>
                      <div class="reply_item_content mt-10 mb-10">{{ e.content }}</div>
                    </div>
                    <div v-if='"1" === commentItem.showMoreReply' class="cursor-pointer" style="color: #2f54ea" @click='commentItem.showMoreReply = "-1"'>收起&lt;&lt;</div>
                  </el-collapse-item>
                </el-collapse>
              </div>
            </div>
          </div>
        </div>
        <div class="fz-12 cursor-pointer" style="color: #2f54ea" @click="readMoreComment">阅读所有评论</div>
      </div>
      <div class="box_left_other">
        <div class="left_other_title mb-30 fz-16 font-bold">其他信息</div>
        <div class="left_other_content">
          <div class="other_content_item mb-30">
            <div class="content_item_label fz-12 color-999">更新日期</div>
            <div class="content_item_value font-bold">&#32;{{ $moment(1e3 * appDetail.product.update_time).format("YYYY-MM-DD HH:mm") }}</div>
          </div>
          <div class="other_content_item mb-30">
            <div class="content_item_label fz-12 color-999">大小</div>
            <div class="content_item_value font-bold">{{ appDetail.product.filesize }}</div>
          </div>
          <div class="other_content_item mb-30">
            <div class="content_item_label fz-12 color-999">购买次数</div>
            <div class="content_item_value font-bold">{{ appDetail.product.purchases }}</div>
          </div>
          <div class="other_content_item mb-30">
            <div class="content_item_label fz-12 color-999">当前版本</div>
            <div class="content_item_value font-bold">{{ appDetail.product.version }}</div>
          </div>
          <div class="other_content_item mb-30">
            <div class="content_item_label fz-12 color-999">开发者</div>
            <div class="content_item_value font-bold">{{ appDetail.developer.name }}</div>
          </div>
        </div>
      </div>
    </div>
    <div v-if="clientWidth &gt; 768" class="info_box_right fl">
      <div class="box_right_title flex-between">
        <span v-if="appDetail.other_app.length" class="fz-14">相似应用</span>
        <el-button v-if="appDetail.other_app.length &gt;= 6" size="mini" type="primary" plain="" @click="seeMore">查看更多 </el-button>
      </div>
      <div class="box_right_recommend">
        <div v-for="(item, s) in appDetail.other_app" :key='s + "recom"' class="right_recommend_item mb-20 cursor-pointer" @click="toAnotherApp(item)">
          <div class="recommend_item_title clearfix">
            <div class="item_title_img fl mr-20">
              <el-image class="w-100 h-100" :src="item.icon[0]" fit="contain">
                <div class="fz-12 color-999" style="color: #999" slot="placeholder">加载中...</div>
                <div class="fz-12 color-999" style="color: #999" slot="error">加载中...</div>
              </el-image>
            </div>
            <div class="item_title_box fl">
              <div>
                <div class="title_box_name mb-10">{{ item.name }}</div>
                <div class="title_box_rate">
                  <el-rate :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" disabled="" v-model="item.app_score"></el-rate>
                </div>
              </div>
            </div>
          </div>
          <div class="recommend_item_desc fz-12 color-999">{{ item.info }}</div>
        </div>
      </div>
    </div>
  </div>
  <loginDia ref="loginDia" :visible="loginVis" title="使用智简魔方官网账号登录" @update:visible="loginVis = $event" @login-success="loginCallBack" @user-name="getUserName"></loginDia>
  <configDia ref="configDia" :visible="configVis" title="配置" @update:visible="configVis = $event" @config-success="configCallBack"></configDia>
  <orderDia ref="orderDia" :visible="orderVis" title="支付订单" @update:visible="orderVis = $event" @order-success="orderCallBack"></orderDia>
  <payDia ref="payDia" :visible="payVis" title="结算" @update:visible="payVis = $event" @pay-success="payCallBack"></payDia>
  <el-dialog :title='appDetail.product.my_evaluation.username ? "追加评论" : "发布评论"' :visible="commentDialogVis" width="500px" @update:visible="commentDialogVis = $event" @close="commentDialogClose">
    <el-form ref="addComment" :model="addCommentFormData" label-width="120px">
      <el-form-item label="评论" prop="content" :rules='[{   required: true,   message: "评论内容不能为空",   trigger: "blur" }]'>
        <el-input :style='{   width: "260px" }' type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" placeholder="请输入" v-model="addCommentFormData.content"></el-input>
      </el-form-item>
      <el-form-item v-if="!appDetail.product.my_evaluation.username" label="星级" prop="content">
        <el-rate style="margin-top: 10px" :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" void-icon-class="el-icon-star-on" v-model="addCommentFormData.score"></el-rate>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="commentDialogVis = false">取 消</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="addCommentSubmit">发布</el-button>
    </span>
  </el-dialog>
  <el-dialog title="回复评论" :visible="replyDialogVis" width="500px" @update:visible="replyDialogVis = $event" @close="replyDialogClose">
    <el-form ref="replyCommentRef" :model="addCommentFormData" label-width="120px">
      <el-form-item label="评论" prop="content" :rules='[{   required: true,   message: "评论内容不能为空",   trigger: "blur" }]'>
        <el-input :style='{   width: "260px" }' type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" placeholder="请输入" v-model="addCommentFormData.content"></el-input>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="replyDialogVis = false">取 消</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="replySubmit">回复</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 69c2 in js/appInner~f71cff67.a9b2a9f5.js:1:114
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var s = __adminRender0,
    i = __adminStaticRenderFns0,
    o = (a("4160"), a("a9e3"), a("ac1f"), a("841c"), a("159b"), a("96cf"), a("1da1")),
    r = a("7ce2"),
    l = a.n(r),
    n = a("a27e");
  function c(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t)
    });
  }
  function p(t) {
    return Object(n["a"])({
      url: "app_store/favorite/app/".concat(t),
      method: "post"
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "app_store/favorite/app/".concat(t),
      method: "delete"
    });
  }
  function d(t, e) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t, "/evaluation"),
      params: e
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "app_store/app/".concat(t.id, "/evaluation"),
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(n["a"])({
      url: "app_store/evaluation/".concat(t),
      method: "delete"
    });
  }
  function v(t) {
    return Object(n["a"])({
      url: "app_store/evaluation/".concat(t.id, "/evaluate"),
      method: "post",
      data: t
    });
  }
  function f(t) {
    return Object(n["a"])({
      url: "app_store/evaluation/".concat(t, "/like"),
      method: "post"
    });
  }
  function g(t) {
    return Object(n["a"])({
      url: "app_store/evaluation/".concat(t, "/like"),
      method: "delete"
    });
  }
  var b = a("a3ab"),
    C = a("4360"),
    h = a("b8c7"),
    y = a("42f7"),
    D = a("43b4"),
    x = a("1169"),
    w = a("9146"),
    k = a("7ac2"),
    $ = {
      inject: ["reload"],
      components: {
        loginDia: y["a"],
        configDia: D["a"],
        orderDia: x["a"],
        payDia: w["a"],
        Loading: k["a"]
      },
      filters: {
        appTypeFilter: function (t) {
          switch (t) {
            case "addons":
              return "插件";
            case "gateways":
              return "支付接口";
            case "servers":
              return "模块";
            case "systems":
              return "官方应用";
          }
        }
      },
      data: function () {
        return {
          updateLoading: !1,
          uniLoading: !1,
          installLoading: !1,
          appId: this.$route.query.id,
          loginVis: !1,
          configVis: !1,
          orderVis: !1,
          payVis: !1,
          loginInfo: {
            isLogin: !1,
            username: ""
          },
          appDetail: {
            currency: {},
            developer: {},
            other_app: [],
            product: {
              app_images: [],
              evaluation: [],
              my_evaluation: {
                showMoreReply: "-1",
                reply: []
              },
              icon: [],
              pricing: {
                annually: "",
                monthly: ""
              },
              scores: {
                five: 0,
                four: 0,
                one: 0,
                three: 0,
                two: 0
              }
            },
            product_type: {}
          },
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "score",
            score: ""
          },
          tabCommentList: [],
          activeName: "detail",
          showMoreDetail: !1,
          commentDialogVis: !1,
          addCommentFormData: {
            content: "",
            score: 1
          },
          btnLoading: !1,
          replyDialogVis: !1,
          avatarColor: "",
          pageLoading: !1
        };
      },
      created: function () {
        this.getAppDetail();
      },
      mounted: function () {},
      methods: {
        getAppDetail: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, e.next = 3, c(t.appId);
                case 3:
                  a = e.sent, s = a.data, t.pageLoading = !1, 200 !== s.status ? t.$message.error(s.msg) : ((s.data.product.evaluation || []).forEach(function (t) {
                    t.reply = t.reply || [], t.showMoreReply = "-1", t.avatarColor = Object(h["a"])(t.username), (t.reply || []).forEach(function (t) {
                      t.avatarColor = Object(h["a"])(t.username);
                    });
                  }), Array.isArray(s.data.product.my_evaluation) ? s.data.product.my_evaluation = {
                    showMoreReply: "-1",
                    reply: []
                  } : (s.data.product.my_evaluation.showMoreReply = "-1", s.data.product.my_evaluation.avatarColor = Object(h["a"])(s.data.product.my_evaluation.username), (s.data.product.my_evaluation.reply || []).forEach(function (t) {
                    t.avatarColor = Object(h["a"])(t.username);
                  })), t.appDetail = s.data, t.loginInfo.isLogin = s.is_login, t.loginInfo.username = s.username, C["b"].setLogin(s.is_login), C["b"].setUserName(s.username));
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toggleFavorite: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s, i, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (!t.appDetail.product.in_favorite) {
                    e.next = 8;
                    break;
                  }
                  return e.next = 3, m(t.appId);
                case 3:
                  a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : (t.getAppDetail(), t.$message.success(s.msg)), e.next = 13;
                  break;
                case 8:
                  return e.next = 10, p(t.appId);
                case 10:
                  i = e.sent, o = i.data, 200 !== o.status ? t.$message.error(o.msg) : (t.getAppDetail(), t.$message.success(o.msg));
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        loginCallBack: function (t) {
          t && (C["b"].setLogin(!0), this.loginVis = !1, this.$refs.loginDia.formData.username = "", this.$refs.loginDia.formData.password = "", this.getAppDetail());
        },
        getUserName: function (t) {
          C["b"].setUserName(t), this.avatarColor = Object(h["a"])(t);
        },
        configCallBack: function (t) {
          var e = this;
          t && (this.orderVis = !0, setTimeout(function () {
            e.configVis = !1, Object.assign(e.$refs.configDia, e.$refs.configDia.$options.data());
          }, 200));
        },
        orderCallBack: function (t, e) {
          var a = this;
          if (1 === e) return this.orderVis = !1, this.getAppDetail(), void Object.assign(this.$refs.orderDia, this.$refs.orderDia.$options.data());
          t && (this.payVis = !0, setTimeout(function () {
            a.orderVis = !1, Object.assign(a.$refs.orderDia, a.$refs.orderDia.$options.data());
          }, 100));
        },
        payCallBack: function (t) {
          t && (this.$refs.payDia.close(), this.payVis = !1, Object.assign(this.$refs.payDia, this.$refs.payDia.$options.data()), this.getAppDetail());
        },
        goBuy: function () {
          this.storeIsLogin ? (this.$refs.configDia.id = this.appId, this.configVis = !0) : (this.$message.error("请先登录再购买"), this.loginVis = !0);
        },
        installApp: function () {
          var t = this;
          this.$confirm("将安装此应用, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            t.installLoading = !0, Object(b["g"])(t.appId).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : t.$message.success(e.data.msg), t.installLoading = !1, t.getAppDetail();
            });
          }).catch(function () {});
        },
        uniApp: function () {
          var t = this;
          this.$confirm("将卸载此应用, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            t.uniLoading = !0, Object(b["k"])(t.appId).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : t.$message.success(e.data.msg), t.getAppDetail(), t.uniLoading = !1;
            });
          }).catch(function () {});
        },
        update: function () {
          var t = this;
          this.$confirm("将更新此应用, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            t.updateLoading = !0, Object(b["l"])(t.appId).then(function (e) {
              200 !== e.data.status ? (t.$message.error(e.data.msg), t.updateLoading = !1) : (t.$message.success(e.data.msg), t.updateLoading = !1), t.getAppDetail();
            });
          }).catch(function () {});
        },
        commentDialogClose: function () {
          this.$refs.addComment.resetFields(), this.$refs.addComment.clearValidate();
        },
        addCommentSubmit: function () {
          var t = this;
          this.$refs.addComment.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(a) {
              var s, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    if (t.appDetail.product.my_evaluation.username) {
                      e.next = 13;
                      break;
                    }
                    return t.btnLoading = !0, t.addCommentFormData.id = t.appId, e.next = 7, u(t.addCommentFormData);
                  case 7:
                    s = e.sent, i = s.data, t.btnLoading = !1, 200 !== i.status ? t.$message.error(i.msg) : (t.getAppDetail(), t.$message.success(i.msg), t.commentDialogVis = !1), e.next = 15;
                    break;
                  case 13:
                    t.addCommentFormData.id = t.appDetail.product.my_evaluation.id, t.addCommentAgain();
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        addCommentAgain: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.addCommentFormData.score = void 0, t.btnLoading = !0, e.next = 4, v(t.addCommentFormData);
                case 4:
                  a = e.sent, s = a.data, t.btnLoading = !1, 200 !== s.status ? t.$message.error(s.msg) : (t.getAppDetail(), t.$message.success(s.msg), t.commentDialogVis = !1, t.replyDialogVis = !1);
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getCommentList: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, d(t.appId, t.search);
                case 2:
                  a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : ((s.data.evaluation || []).forEach(function (t) {
                    t.showMoreReply = "-1", t.avatarColor = Object(h["a"])(t.username), (t.reply || []).forEach(function (t) {
                      t.avatarColor = Object(h["a"])(t.username);
                    });
                  }), t.tabCommentList = s.data.evaluation);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        readMoreComment: function () {
          this.activeName = "comment", document.getElementById("Top").scrollIntoView();
        },
        editMyComment: function () {
          this.addCommentFormData.content = this.appDetail.product.my_evaluation.content, this.addCommentFormData.score = this.appDetail.product.my_evaluation.score, this.commentDialogVis = !0;
        },
        deleteMyComment: function () {
          var t = this;
          this.$confirm("确定删除此评论？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            _(t.appDetail.product.my_evaluation.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : t.$message.success(e.data.msg), t.getAppDetail();
            });
          }).catch(function () {});
        },
        commentLikeToggle: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function s() {
            var i, o, r, l;
            return regeneratorRuntime.wrap(function (s) {
              while (1) switch (s.prev = s.next) {
                case 0:
                  if (!t.is_like) {
                    s.next = 8;
                    break;
                  }
                  return s.next = 3, g(t.id);
                case 3:
                  i = s.sent, o = i.data, 200 !== o.status ? a.$message.error(o.msg) : ("tab" === e ? a.getCommentList() : a.getAppDetail(), a.$message.success(o.msg)), s.next = 13;
                  break;
                case 8:
                  return s.next = 10, f(t.id);
                case 10:
                  r = s.sent, l = r.data, 200 !== l.status ? a.$message.error(l.msg) : ("tab" === e ? a.getCommentList() : a.getAppDetail(), a.$message.success(l.msg));
                case 13:
                case "end":
                  return s.stop();
              }
            }, s);
          }))();
        },
        replyComment: function (t) {
          this.addCommentFormData.id = t.id, this.replyDialogVis = !0;
        },
        replySubmit: function () {
          var t = this;
          this.$refs.replyCommentRef.validate(function (e) {
            if (!e) return !1;
            t.addCommentAgain();
          });
        },
        replyDialogClose: function () {
          this.addCommentFormData.content = "", this.$refs.replyCommentRef.clearValidate();
        },
        seeMore: function () {
          this.$router.push({
            name: "appList",
            params: {
              seeMore: this.appDetail.product.app_type
            }
          });
        },
        toAnotherApp: function (t) {
          this.$router.push({
            query: l()(this.$route.query, {
              id: t.id
            })
          }).catch(function () {}), this.appId = t.id, this.getAppDetail();
        },
        load: function () {
          var t = this;
          (this.tabCommentList || []).forEach(function (e) {
            t.tabCommentList.push(e);
          }), this.testNum += 1;
        }
      },
      computed: {
        clientWidth: function () {
          return document.body.clientWidth;
        },
        storeName: function () {
          return C["c"].username || this.loginInfo.username;
        },
        storeIsLogin: function () {
          return C["c"].isLogin || this.loginInfo.isLogin;
        }
      },
      watch: {
        activeName: function (t) {
          "comment" === t && this.getCommentList();
        }
      }
    },
    z = $,
    L = (a("977d"), a("2877")),
    M = Object(L["a"])(z, s, i, !1, null, "1c81148c", null);
  e["default"] = M.exports;
}
</script>

<style scoped data-scope="data-v-1c81148c">
::v-deep {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
pre {
  white-space: pre-wrap;
}
::v-deep .el-form-item__error {
  top: 104%;
}
.box .app_info_box {
  width: 1320px;
  margin: 30px auto;
}
.box .app_info_box .info_box_left {
  width: 890px;
  margin-right: 30px;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item {
  min-height: 120px;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_title .item_title_userbox .title_userbox_img {
  width: 50px;
  height: 50px;
  background-color: #ced1e2;
  -webkit-box-shadow: 0 4px 15px 1px rgba(6,75,179,.08);
  box-shadow: 0 4px 15px 1px rgba(6,75,179,.08);
  border-radius: 50%;
  color: #fff;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_title .item_title_userbox .title_userbox_user {
  height: 50px;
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
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_title .item_title_opt {
  color: #e6e8f0;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_title .item_title_opt .el-icon-edit {
  color: #2f54ea;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_title .item_title_opt .is_like {
  color: #da4a1c !important;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply {
  background-color: #f3f6f9;
  border-radius: 4px;
  font-size: 14px;
  color: #2f54ea;
  padding: 0 20px;
  margin-bottom: 30px;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply::v-deep .el-collapse {
  border: none;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply::v-deep .el-collapse-item__header {
  height: 30px;
  line-height: 30px;
  background-color: transparent;
  color: #2f54ea;
  border-bottom: none;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply::v-deep .el-collapse-item__wrap {
  background-color: transparent;
  border-bottom: none;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply::v-deep .el-collapse-item__content {
  color: #999;
  padding: 15px 0;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply::v-deep .el-collapse-item__arrow {
  opacity: 0;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_heightauto {
  height: auto;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_item .reply_item_title .item_title_userbox .title_userbox_img {
  width: 40px;
  height: 40px;
  background-color: #ced1e2;
  -webkit-box-shadow: 0 4px 15px 1px rgba(6,75,179,.08);
  box-shadow: 0 4px 15px 1px rgba(6,75,179,.08);
  border-radius: 50%;
  color: #fff;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_item .reply_item_title .item_title_userbox .title_userbox_user {
  height: 40px;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_item .reply_item_title .item_title_opt {
  color: #e6e8f0;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_item .reply_item_title .item_title_opt .el-icon-edit {
  color: #2f54ea;
  font-size: 16px;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_reply .item_reply_item .reply_item_title .item_title_opt .is_like {
  color: #da4a1c;
}
.box .app_info_box .info_box_left .comment_all_list .all_list_item .list_item_replyOpen::v-deep .el-collapse-item__header {
  display: none !important;
}
.box .app_info_box .info_box_left .box_left_appinfo {
  width: 100%;
  min-height: 660px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  border-radius: 15px;
  padding: 40px;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_img {
  width: 180px;
  height: 180px;
  -webkit-box-shadow: 0 4px 9px 1px #cdd7e3;
  box-shadow: 0 4px 9px 1px #cdd7e3;
  border-radius: 15px;
  overflow: hidden;
  padding: 20px;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_base {
  height: 180px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_base .top_base_title {
  font-size: 20px;
  font-weight: 700;
  letter-spacing: 0;
  color: #000;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_base .top_base_collect {
  color: #da4a1c;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_base .top_base_author {
  color: #2f54ea;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_base .top_base_price .base_price_num {
  color: #db440f;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_buynow {
  height: 180px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: end;
  -ms-flex-align: end;
  align-items: flex-end;
  padding: 20px 0 10px 0;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_top .appinfo_top_buynow .appinfo_top_rate {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom::v-deep .el-tabs__item {
  font-size: 12px;
  color: #999;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom::v-deep .el-tabs__item.is-active {
  color: #2f54ea;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom::v-deep .el-carousel__item--card.is-active {
  width: 356px;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_carousel .el-carousel__item h3 {
  color: #475669;
  font-size: 14px;
  opacity: .75;
  line-height: 200px;
  margin: 0;
  text-align: center;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_desc {
  line-height: 24px;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_desc .detail_desc_text {
  height: 48px;
  overflow: hidden;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_desc .detail_desc_textall {
  height: auto;
}
.box .app_info_box .info_box_left .box_left_appinfo .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_desc .detail_desc_more {
  font-size: 12px;
  line-height: 24px;
  color: #2f54ea;
}
.box .app_info_box .info_box_left .box_left_comment {
  width: 100%;
  min-height: 300px;
  max-height: 1200px;
  overflow: auto;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  border-radius: 15px;
  padding: 30px 37px;
}
.box .app_info_box .info_box_left .box_left_comment .left_comment_all .comment_all_statistics .all_statistics_text {
  height: 155px;
}
.box .app_info_box .info_box_left .box_left_comment .left_comment_all .comment_all_statistics .all_statistics_chart {
  width: 200px;
  height: 155px;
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
}
.box .app_info_box .info_box_left .box_left_comment .left_comment_all .comment_all_statistics .all_statistics_chart .statistics_chart_item {
  width: 200px;
  height: 20px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .app_info_box .info_box_left .box_left_comment .left_comment_all .comment_all_statistics .all_statistics_chart .statistics_chart_item::v-deep .el-progress-bar__inner {
  background: transparent;
}
.box .app_info_box .info_box_left .box_left_comment .left_comment_all .comment_all_statistics .all_statistics_chart .statistics_chart_item .progress-clear {
  width: 200px;
}
.box .app_info_box .info_box_left .box_left_other {
  width: 100%;
  height: 220px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  border-radius: 15px;
  padding: 30px;
}
.box .app_info_box .info_box_left .box_left_other .left_other_content {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  grid-gap: 0 10px;
}
.box .app_info_box .info_box_left .box_left_other .left_other_content .content_item_label {
  margin-bottom: 10px;
}
.box .app_info_box .info_box_right {
  width: 400px;
}
.box .app_info_box .info_box_right .box_right_title {
  padding-bottom: 20px;
}
.box .app_info_box .info_box_right .box_right_recommend .right_recommend_item {
  width: 400px;
  height: 150px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.12);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.12);
  border-radius: 4px;
  padding: 20px;
}
.box .app_info_box .info_box_right .box_right_recommend .right_recommend_item .recommend_item_title {
  margin-bottom: 12px;
}
.box .app_info_box .info_box_right .box_right_recommend .right_recommend_item .recommend_item_title .item_title_img {
  width: 66px;
  height: 66px;
  background-color: #f7f7f7;
  -webkit-box-shadow: 0 4px 9px 1px #cdd7e3;
  box-shadow: 0 4px 9px 1px #cdd7e3;
  border-radius: 15px;
  padding: 6px;
}
.box .app_info_box .info_box_right .box_right_recommend .right_recommend_item .recommend_item_title .item_title_box {
  height: 66px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .app_info_box .info_box_right .box_right_recommend .right_recommend_item .recommend_item_title .item_title_box .title_box_name {
  font-size: 16px;
  line-height: 17px;
  color: #000;
  font-weight: 700;
}
.box .app_info_box .info_box_right .box_right_recommend_sticky {
  position: -webkit-sticky;
  position: sticky;
  top: 48px;
}
@media screen and (max-width:768px) {
  .app_info_box,.info_box_left {
    width: 100% !important;
  }
  .appinfo_top_buynow {
    float: left !important;
    height: 100px !important;
    -webkit-box-align: start !important;
    -ms-flex-align: start !important;
    align-items: flex-start !important;
  }
  .appinfo_top_base {
    height: auto !important;
    margin-top: 20px !important;
  }
  .left_appinfo_bottom::v-deep .el-carousel__item--card.is-active {
    width: 150px !important;
  }
  .left_appinfo_bottom .appinfo_bottom_detail .bottom_detail_carousel .el-carousel__item h3 {
    line-height: 120px !important;
  }
}
</style>
