<!-- 网络配置 -->
<p class="com-tit">@{{lang.net_config}}</p>
<!-- 线路 -->
<el-form-item :label="lang.mf_line">
  <el-radio-group v-model="lineName" @input="changeLine">
    <el-radio-button :label="c.name" v-for="(c,cInd) in calcLineList" :key="cInd">
    </el-radio-button>
  </el-radio-group>
</el-form-item>
<!-- 公网IP -->
<el-form-item :label="lang.common_cloud_title3">
  <el-radio-group v-model="ipName" @input="changeIp($event)" v-if="activeName === 'fixed'">
    <el-radio-button :label="calcIpUnit(c.value)" v-for="(c,cInd) in ipData" :key="cInd">
    </el-radio-button>
  </el-radio-group>
  <span class="only-show" v-else>
    @{{calcIpNum}}@{{lang.mf_one}}
  </span>
</el-form-item>
<!-- 带宽 -->
<el-form-item :label="lang.mf_bw" v-if="lineDetail.bill_type === 'bw' && lineDetail.bw.length > 0">
  <template v-if="activeName === 'fixed'">
    <!-- 单选 -->
    <el-radio-group v-model="params.bw" v-if="bwType === 'radio'" @input="changeBw">
      <el-radio-button :label="c.value === 'NC' ? 'NC' : c.value * 1" v-for="(c,cInd) in calcBwRange" :key="c.value"
        :class="{'com-dis': c.disabled}">
        @{{c.value === 'NC' ? c.value_show == '' ? lang.actual_bw : c.value_show : (c.value + 'M')}}
      </el-radio-button>
    </el-radio-group>
    <el-tooltip effect="light" v-else :content="lang.mf_range + bwTip" placement="top-end">
      <div class="slider-box" v-if="calcBwRange.length > 0" >
        <el-slider v-model="params.bw" :step="1" :show-tooltip="false"
          :min="calcBwRange[0] * 1"
          :max="calcBwRange[calcBwRange.length -1] * 1" @change="changeBwNum">
        </el-slider>
        <el-input-number v-model="params.bw" @change="changeBwNum"
          :min="calcBwRange[0] * 1" :max="calcBwRange[calcBwRange.length -1] * 1" size="small">
        </el-input-number>
      </div>
    </el-tooltip>
  </template>
  <span class="only-show" v-else>
    @{{calcBwNum}}M
  </span>
</el-form-item>
<el-form-item label=" "
  v-if="lineDetail.bw && lineDetail.bw[0].type !== 'radio'  && calcBwRange.length > 0 && activeName === 'fixed'">
  <div class="marks">
    <!-- <span class="item" v-for="(item,index) in Object.keys(bwMarks)">@{{bwMarks[item]}}Mbps</span> -->
    <span class="item">@{{bwMarks['0']}}M</span>
    <span class="item">@{{bwMarks['100']}}M</span>
  </div>
</el-form-item>
<!-- 流量 -->
<el-form-item :label="lang.mf_flow" v-if="lineDetail.bill_type === 'flow' && lineDetail.flow.length > 0">
  <el-radio-group v-model="params.flow" @input="changeFlow">
    <el-radio-button :label="c.value" v-for="(c,cInd) in calcFlowList" :key="cInd">
      @{{c.value > 0 ? (c.value + 'G') : lang.mf_tip28}}
    </el-radio-button>
  </el-radio-group>
</el-form-item>
<!-- 防御 -->
<el-form-item :label="lang.mf_defense" v-if="lineDetail.defence && lineDetail.defence.length >0">
  <el-radio-group v-model="defenseName">
    <el-radio-button :label="c.value == 0 ? lang.no_defense : (c.value + 'G')"
      v-for="(c,cInd) in lineDetail.defence" :key="cInd" @click.native="chooseDefence($event,c)">
    </el-radio-button>
  </el-radio-group>
</el-form-item>
<p class="com-tit">@{{lang.system_config}}</p>
