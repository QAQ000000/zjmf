<template>
<div class="workOrder">
  <h5 class="mt-0">{{ $lang.work_order_list_hint }}</h5>
  <el-alert v-if="haveNew" style="margin-bottom: 10px" :title="$lang.attention_new_work_order" type="warning" :closable="false"></el-alert>
  <audio preload="auto" id="audio" src="media/ticket_music.3882b501.mp3"></audio>
  <div class="autorefresh">
    <span style="font-size: 12px; color: #798494; margin-right: 10px">{{ $lang.automatically_refresh }}</span>
    <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.please_choose" @change="autoRefreshHandleClick" v-model="autoRefreshTime">
      <el-option :label="$lang.no_refresh" value="never"></el-option>
      <el-option :label="$lang.thirty_second" value="0.5"></el-option>
      <el-option :label="$lang.one_minute" value="1"></el-option>
      <el-option :label="$lang.two_minute" value="2"></el-option>
      <el-option :label="$lang.three_minute" value="3"></el-option>
      <el-option :label="$lang.ten_minute" value="10"></el-option>
      <el-option :label="$lang.fifteen_minute" value="15"></el-option>
      <el-option :label="$lang.thrty_minute" value="30"></el-option>
    </el-select>
  </div>
  <el-tabs type="card" @tab-click="handleClick" v-model="activeName">
    <el-tab-pane v-for="(e, t) in statusCustomOptions" :key="t" :label="e.title" :name="e.id"></el-tab-pane>
  </el-tabs>
  <div class="search_warpper"></div>
  <el-row class="mt-10 mb-10">
    <el-col :md="24">
      <el-button size="small" type="success" icon="el-icon-plus" @click="newTicketHandleClick">&#32;{{ $lang.new_work_order }}</el-button>
      <el-button class="ml-10" size="small" @click="changeSearchWarpper">&#32;{{ searchWarpper ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <template v-if="searchWarpper">
      <el-form ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="search" label-width="90px">
        <el-form-item prop="uid" :label="$lang.client">
          <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
            <template slot-scope="{ item: a }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ a.username }}</span>
                  <span>{{ a.companyname ? " (" + a.companyname + ")" : "" }}</span>
                  <span>{{ a.id ? " - #" + a.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ a.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item prop="dptid" :label="$lang.department">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.dptid">
            <el-option v-for="(e, t) in deptOptions" :key="e.id + t" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="status" :label="$lang.state">
          <el-select :style='{   width: "160px" }' size="small" clearable="" :placeholder="$lang.select_state" v-model="search.status">
            <el-option v-for="(e, t) in statusOptions" :key="e.id + t" :style="{   color: e.color }" :label="e.title" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="priority" :label="$lang.priority">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.priority">
            <el-option v-for="(e, t) in priorityLevelOptions" :key="e.id + t" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="content" :label="$lang.work_order_title_content" :label-width='"US" === $lang.display_flag ? "120px" : "90px"'>
          <el-input :style='{   width: "160px" }' size="small" @keyup.enter.native="searchHandleClick" v-model="search.content"></el-input>
        </el-form-item>
        <el-form-item prop="tid" :label="$lang.work_order_num">
          <el-input :style='{   width: "160px" }' size="small" @keyup.enter.native="searchHandleClick" v-model="search.tid"></el-input>
        </el-form-item>
        <el-form-item label=" ">
          <el-button size="mini" type="primary" @click="searchHandleClick">{{ $lang.demand }}</el-button>
          <el-button size="mini" @click="resetHandleClick">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </template>
  </transition>
  <el-table class="mt-10" style="width: 100%" :data="ticketTableData" border="" @sort-change="sortChange" @selection-change="handleSelectionChange">
    <div slot="empty">
      <span v-if="!ticketTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(ticketTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="45"></el-table-column>
    <el-table-column prop="id" label="ID" sortable="" width="80">
      <template slot-scope="t">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: t.row.id,     tid: t.row.tid   } }'>
          <el-link @click="toDetail(t.row.id, t.row.tid)">{{ t.row.tid }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="title" :label="$lang.work_order_title">
      <template slot-scope="t">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: t.row.id,     tid: t.row.tid   } }'>
          <el-link :style='{   "font-weight": t.row.admin_unread ? "600" : "400" }' @click="toDetail(t.row.id, t.row.tid)">{{ t.row.title }}</el-link>
        </router-link>
        <span v-if="t.row.admin_unread" class="newIcon">
          <i class="iconfont icon-new"></i>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="user_name" :label="$lang.submitter">
      <template slot-scope="t">
        <span v-if="0 === t.row.uid">{{ t.row.user_name }}</span>
        <router-link v-else :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.user_name }}</el-link>
        </router-link>
        <el-tag v-if="1 === t.row.is_receive" class="ml-10" type="mini">{{ $lang.downstream_api_sub }}</el-tag>
        <el-tag v-if="1 === t.row.is_deliver" class="ml-10" type="mini">{{ $lang.api_upstream }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column prop="status_title" :label="$lang.state" sortable="" width="90">
      <template slot-scope="t">
        <span v-if="1 === t.row.deliver_status || 2 === t.row.deliver_status" :style="{   color: t.row.statusColor }">&#32;{{ t.row.deliver_status_title }}&#32;</span>
        <span v-else :style="{   color: t.row.statusColor }">{{ t.row.status_title }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="handle_name" :label="$lang.handler" width="90">
      <template slot-scope="{ row: a }">&#32;{{ a.handle_name || "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="department_name" :label="$lang.department" width="120"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.submit_time" sortable="" width="135" align="center">
      <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="last_reply_time" :label="$lang.last_reply" width="120">
      <template slot-scope="t">&#32;{{ $timeDiff(1e3 * t.row.last_reply_time) }}&#32;</template>
    </el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :md="24">&#32;{{ $lang.selected_item }}: <el-button size="small" :loading="closeLoading" @click="closeTicketHandleClick">{{ $lang.shut_down }}</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteTicketHandleClick">{{ $lang.delete }}&#32;</el-button></el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// @include ./SupportTicket/ticket-list.js
</script>

<style scoped data-scope="data-v-754dded1">
.search_warpper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
}
.newIcon {
  height: 100%;
  margin-left: 8px;
}
.newIcon .iconfont {
  color: #e84c1b;
  vertical-align: bottom;
  font-size: 25px;
}
.workOrder {
  position: relative;
}
.autorefresh {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  position: absolute;
  right: 0;
  z-index: 1;
}
@media screen and (max-width:900px) {
  .autorefresh {
    position: static;
    margin-bottom: 10px;
  }
}
</style>
