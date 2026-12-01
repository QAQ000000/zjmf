<el-form-item :label="lang.common_cloud_label1">
  <el-tabs v-model="country" @tab-click="changeCountry" :class="{pHide: dataList.length === 1}">
    <el-tab-pane :label="item.name" :name="String(item.id)" v-for="item in dataList" :key="item.id">
      <el-radio-group v-model="city" @input="changeCity($event,item.city)">
        <el-radio-button :label="c.name" v-for="(c,cInd) in item.city" :key="cInd">
        </el-radio-button>
      </el-radio-group>
    </el-tab-pane>
  </el-tabs>
  <p class="s-tip">@{{lang.mf_tip1}}&nbsp;<span>@{{lang.mf_tip2}}</span>@{{lang.mf_tip3}}</p>
</el-form-item>
<!-- 可用区 -->
<el-form-item :label="lang.usable_area">
  <el-radio-group v-model="area_name" @input="changeArea">
    <el-radio-button :label="c.name" v-for="(c,cInd) in calcAreaList" :key="cInd">
    </el-radio-button>
  </el-radio-group>
  <p class="s-tip">@{{lang.mf_tip10}}</p>
</el-form-item>
<!-- 机型配置 -->
<p class="com-tit">@{{lang.model_config}}</p>
<el-form-item :label="lang.mf_specs" v-if="activeName === 'fixed'">
  <div class="top-select">
    <el-select v-model="curCpu" :placeholder="lang.choose_cpu" clearable>
      <el-option v-for="item in cpuSelect" :key="item.value" :label="item.label" :value="item.value">
      </el-option>
    </el-select>
    <el-select v-model="curMemory" :placeholder="lang.choose_memory" clearable>
      <el-option v-for="item in memorySelect" :key="item.value" :label="item.label" :value="item.value">
      </el-option>
    </el-select>
  </div>
  <el-table :data="calcModel" max-height="270" row-class-name="tableRowClassName" tooltip-effect="light">
    <el-table-column prop="" width="55">
      <template slot-scope="{row}">
        <el-radio v-model="params.model_config_id" :label="row.id" @input="changeModelId"></el-radio>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="lang.mf_model" show-overflow-tooltip>
    </el-table-column>
    <el-table-column prop="cpu" :label="lang.mf_cpu" show-overflow-tooltip>
    </el-table-column>
    <el-table-column prop="gpu" :label="lang.mf_gpu" show-overflow-tooltip>
      <template slot-scope="{row}">
        @{{row.gpu || '--'}}
      </template>
    </el-table-column>
    <el-table-column prop="cpu_param" :label="lang.mf_cpu_param" show-overflow-tooltip>
    </el-table-column>
    <el-table-column prop="memory" :label="lang.cloud_memery" show-overflow-tooltip>
    </el-table-column>
    <el-table-column prop="disk" :label="lang.mf_disk" show-overflow-tooltip>
    </el-table-column>
  </el-table>
</el-form-item>

<!-- 增值选配 -->
<template v-if="filterConfig.id">
  <!-- 内存 -->
  <el-form-item :label="lang.optional_memory" class="switch-item" v-if="filterConfig.optional_memory.length > 0 ">
    <el-switch v-model="memorySwitch" active-color="#0052D9"
      @change="changeDiskSwitch($event,'optional_memory')"></el-switch>
  </el-form-item>
  <template v-if="memorySwitch && filterConfig.optional_memory.length > 0">
    <el-form-item :label="lang.add_memory">
      <div class="opt-content" :class="{empty: params.optional_memory.length === 0}"
        v-if="params.optional_memory.length > 0">
        <div class="opt-item" v-for="(item, index) in params.optional_memory" :key="index">
          <el-select v-model="params.optional_memory[index].id"
            :placeholder="`${lang.placeholder_pre2}${lang.cloud_memery}`" @change="changeMemory($event, index)">
            <el-option v-for="item in filterConfig.optional_memory" :key="item.id" :label="item.value"
              :value="item.id" :class="{active: item.checked}"
              :disabled="calcConfigDisabled(item, params.optional_memory[index].num)">
            </el-option>
          </el-select>
          <el-input-number v-model="params.optional_memory[index].num" @change="changeConfig" :min="1"
            :max="calcMemMax(item)" :precision="0" class="config-number">
          </el-input-number>
          <i class="el-icon-remove-outline del" @click="delConfig('optional_memory', index)"></i>
        </div>
      </div>
      <div class="tip-box">
        <p class="add" @click="checkOption('optional_memory')" v-if="showAddMemory">
          <i class="el-icon-circle-plus-outline icon"></i>
          <span>@{{lang.increase_memory}}</span>
        </p>
        <span class="tip">@{{lang.mf_dcim_tip1}}<span
            class="num">@{{calcMemoryNum}}</span>@{{lang.mf_dcim_tip2}}</span>
        <span class="tip" v-if="filterConfig.max_memory_num !== 0 && filterConfig.mem_max !== 0">，</span>
        <span class="tip" v-if="filterConfig.max_memory_num !== 0">
          <span class="num">@{{calcMemoryCapacity}}G</span>@{{lang.common_cloud_label20}}</span>
      </div>
    </el-form-item>
  </template>
  <!-- 硬盘 -->
  <el-form-item :label="lang.optional_disk" class="switch-item" v-if="filterConfig.optional_disk.length > 0 ">
    <el-switch v-model="diskSwitch" active-color="#0052D9"
      @change="changeDiskSwitch($event,'optional_disk')"></el-switch>
  </el-form-item>
  <template v-if="diskSwitch && filterConfig.optional_disk.length > 0">
    <el-form-item :label="lang.add_disk">
      <div class="opt-content" :class="{empty: params.optional_disk.length === 0}"
        v-if="params.optional_disk.length > 0">
        <div class="opt-item" v-for="(item, index) in params.optional_disk" :key="index">
          <el-select v-model="params.optional_disk[index].id" :placeholder="`${lang.placeholder_pre2}`"
            @change="changeConfig">
            <el-option v-for="item in filterConfig.optional_disk" :key="item.id" :label="item.value"
              :value="item.id" :disabled="calcDiskDisabled(item)">
            </el-option>
          </el-select>
          <el-input-number v-model="params.optional_disk[index].num" @change="changeConfig" :min="1"
            :max="calcDiskMax(item)" :precision="0" class="config-number">
          </el-input-number>
          <i class="el-icon-remove-outline del" @click="delConfig('optional_disk', index)"></i>
        </div>
      </div>
      <div class="tip-box">
        <p class="add" @click="checkOption('optional_disk')" v-if="showAddDisk">
          <i class="el-icon-circle-plus-outline icon"></i>
          <span>@{{lang.increase_disk}}</span>
        </p>
        <span class="tip" v-if="filterConfig.disk_max_num !== 0">@{{lang.mf_dcim_tip1}}<span
            class="num">@{{calcDiskNum}}</span>@{{lang.mf_dcim_tip3}}</span>
      </div>
    </el-form-item>
  </template>
  <!-- 显卡 -->
  <el-form-item :label="lang.optional_gpu" class="switch-item" v-if="filterConfig.optional_gpu.length > 0 ">
    <el-switch v-model="gpuSwitch" active-color="#0052D9"
      @change="changeDiskSwitch($event,'optional_gpu')"></el-switch>
  </el-form-item>
  <template v-if="gpuSwitch && filterConfig.optional_gpu.length > 0">
    <el-form-item :label="lang.add_gpu">
      <div class="opt-content" :class="{empty: params.optional_gpu.length === 0}"
        v-if="params.optional_gpu.length > 0">
        <div class="opt-item" v-for="(item, index) in params.optional_gpu" :key="index">
          <el-select v-model="params.optional_gpu[index].id" :placeholder="`${lang.placeholder_pre2}`"
            @change="changeConfig">
            <el-option v-for="item in filterConfig.optional_gpu" :key="item.id" :label="item.value" :value="item.id"
              :disabled="calcGpuDisabled(item)">
            </el-option>
          </el-select>
          <el-input-number v-model="params.optional_gpu[index].num" @change="changeConfig" :min="1"
            :max="calcGpuMax(item)" :precision="0" class="config-number">
          </el-input-number>
          <i class="el-icon-remove-outline del" @click="delConfig('optional_gpu', index)"></i>
        </div>
      </div>
      <div class="tip-box">
        <p class="add" @click="checkOption('optional_gpu')" v-if="showAddGpu">
          <i class="el-icon-circle-plus-outline icon"></i>
          <span>@{{lang.increase_gpu}}</span>
        </p>
        <span class="tip" v-if="filterConfig.max_gpu_num !== 0">@{{lang.mf_dcim_tip1}}
          <span class="num">@{{calcGpuNum}}</span>
          @{{lang.mf_dcim_tip12}}
        </span>
      </div>
    </el-form-item>
  </template>
</template>
