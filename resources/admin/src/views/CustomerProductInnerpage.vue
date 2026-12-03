<template>
<div class="inner">
  <div v-if="dataLoading" class="tac" style="font-size: 14px"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</div>
  <div v-if="!(hasProduct || dataLoading)" class="tac">
    <div class="mb-20">{{ noProductMsg }}</div>
    <el-button size="small" type="primary" icon="el-icon-plus" @click="creatOrderHandleClick">&#32;{{ $lang.add_new_order }}</el-button>
  </div>
  <el-form v-if="hasProduct &amp;&amp; !dataLoading" ref="elForm" style="margin-top: -15px" inline="" label-position="top" :model="formData" :rules="rules" label-width="120px">
    <el-row :gutter="5">
      <el-row :gutter="20">
        <el-col :xs="24" :sm="9" :md="4">
          <el-row style="height: 60px!important; display: flex; align-items: center">
            <el-select class="ml-10" :class="proColor" :style='{   width: "200px" }' size="small" clearable="" @change="proSelectChange" v-model="hid">
              <el-option v-for="(t, a) in hostOptions" :key='"host" + a' :label='"#" + t.id + "-" + t.name' :value="t.id">
                <el-row>
                  <el-col :style='{   color: t.domainstatus.color || "" }' :span="12"> #{{ t.id }}-{{ t.name }}</el-col>
                  <el-col class="tar second-row" :span="12">{{ t.type }}</el-col>
                </el-row>
              </el-option>
            </el-select>
          </el-row>
        </el-col>
        <el-col v-if='"" != info_msg' :xs="24" :sm="9">
          <el-row style="height: 60px!important; display: flex; align-items: center">
            <el-alert :title="info_msg" type="error" show-icon="" :closable="false"></el-alert>
            <span style="position: absolute; right: 15px; cursor: pointer; font-size: 12px">
              <router-link :to='{   path: "/customer-cancelreq" }'>
                <el-link style="color: #409eff" type="primary">管理&gt;</el-link>
              </router-link>
            </span>
          </el-row>
        </el-col>
        <el-col v-if='"dcim" === productType &amp;&amp; "bms" !== product.config_option1' class="reinstall" :xs="24" :sm="9" :md="9">
          <div v-if="100 !== progress" class="mr-10">{{ operationName }}: </div>
          <div v-if="operationName === $lang.reinstall_the_system &amp;&amp; 100 !== progress" class="mr-20">&#32;{{ reinstallOsName || reInstallOsInfo.host_data.os }}</div>
          <div v-if="operationName === $lang.rescue_system" class="mr-20" style="max-width: 300px">
            <el-tooltip placement="top" effect="light">
              <div slot="content">{{ operationStepInfo }}</div>
              <span>{{ operationStepInfo }}</span>
            </el-tooltip>
            <i v-if="100 === progress" class="el-icon-circle-close ml-10" style="color: red; cursor: pointer" @click="cancelTask"></i>
          </div>
          <div v-if="operationName === $lang.cracking_password &amp;&amp; 100 !== progress" class="mr-20">&#32;{{ operationStepInfo }}</div>
          <div v-if="100 !== progress" class="mr-20" style="width: 200px">
            <el-row :gutter="10">
              <el-col :span="20">
                <el-progress :percentage="progress" :stroke-width="16" :show-text="false" color="#66c33a"></el-progress>
              </el-col>
              <el-col :span="4">
                <i v-if="100 !== progress" class="el-icon-circle-close" style="color: red; cursor: pointer" @click="cancelHandleClick"></i>
                <i v-if="100 === progress" class="el-icon-success" style="color: #66c33a"></i>
              </el-col>
            </el-row>
          </div>
          <div v-if="pageData.module_power_status &amp;&amp; !powerLoading" class="ml-20">
            <img v-if='"Suspended" === formData.domainstatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOkJDNkI2MDRGQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOkJDNkI2MDUwQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6QkM2QjYwNERDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6QkM2QjYwNEVDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz5MSOHKAAABHUlEQVR42uyXMW6DQBREvxENFCEFDTWKaaBEoY58gtyAG1BGHMBOyQUQHWUOEHEBH8HKFSgiO4IymR9Z1korWaawWVl/pFmt/gziid2GRZIkBD3B7/AKfqDbag938Bv8ZWNZwlv4keYRf4BX+AXOLCybGWFUMcPaOh6TKVpZM9yZs8dnkWESIAESoCAIqK5ratuWoijScp5xxh3uXh0oz3NK05TiOKaiKLScZ5xxh7tXB3Jd97T3fV/L1ZnalUstQAIkQAIkQKYADcNw2vd9r+XqTO1eKnvqA03TUBiG5DgOVVWl5TzzPI/GcfzvTtUCv9K/cocE6N6A9gbx/DBQZxDQJwOV8LcBMMxQMtAOzuAP+DADyOH47mdm+RNgAGI/PIPpVU2sAAAAAElFTkSuQmCC" alt="">
            <el-tooltip v-else class="item" effect="light" :content="powerInfo.msg" placement="top">
              <img v-if='"on" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjRDODFDNTE5QzAwNDExRUFBQkRGRDE5REU4NTMwQzI0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjRDODFDNTFBQzAwNDExRUFBQkRGRDE5REU4NTMwQzI0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NEM4MUM1MTdDMDA0MTFFQUFCREZEMTlERTg1MzBDMjQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NEM4MUM1MThDMDA0MTFFQUFCREZEMTlERTg1MzBDMjQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz4o4YCrAAABr0lEQVR42mK031/AAAQaQNwGxC5AzMtAX/AZiPcAcTUQX2cBEppAfAyIBRgGBoACIBCIHYHYiglItA6gY5AByA1tIAe5Mgwe4AJyEM8gchAPE8MgA6MOGnUQ3R0kwMrDkKMSwOAkZkgTB7GQqiFA2oYhRMYezDYT0mSYcHsNw4+/vwYuhHhYOOFsDwlThtnGxQxK3JID56Bvf3+g8GW5xBhmGBcxeEtaDIyD/v3/jyHGxsTCUKoezlCtGcPAycw+eHKZq7gxwyxgaKnwSA+ebA+KwulGBQx+UlaDpxxiBUZhkVoog4OoweAqGP8z/Kd9OUQM+PXvD8OUO+sZDr6+SHsHoWd7dPD42yuG+qsLGO59fU6fkhpbtoeBnS9OA0vutQzf//6kX9WBDYCqDpBDdrw4Rf+6DB3cB0ZNw9WFDA+/vRyYyvXrn+9w9tbnJxgm3V7H8PPf74Gr7fe+OscgzM7H8ODrS4Yjby4PfPMDlKWXPNwz2mIcddCog0hx0JdB5J4vIAftGUQO2gNyUBUQfxgEjgG5oQrkoOtADGpvbmKADK/RG3yG2g1yw3WAAAMAvMJz/MS/Fh8AAAAASUVORK5CYII=" alt="" @click="getPowerStatus">
              <img v-else-if='"off" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjRGNkFCMUQwQzAwNDExRUFBMERGQ0QwNjRDNzIwQkM0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjRGNkFCMUQxQzAwNDExRUFBMERGQ0QwNjRDNzIwQkM0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NEY2QUIxQ0VDMDA0MTFFQUEwREZDRDA2NEM3MjBCQzQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NEY2QUIxQ0ZDMDA0MTFFQUEwREZDRDA2NEM3MjBCQzQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz5FK+6dAAAClklEQVR42mJ8LCrJAASqQNwBxC5AzMdAX/AJiPcAcQUQ32YEOkgNyDgJxAIMAws+ALEFE5BoHwSOYYC6oY0JGk2DBbgwDUCawQf4mBgGGRh10KiDBtxBjKysDCKrV4AxiE1/BzEyMrDb2jAwi4qCucwSEgwc9nZgzKKiAhGTBIo5OwEZzDR2ENAxgt2dDKJrVzEIL5yHKc8MMU540QIGkeVLGIRnTiPZUSQ5iDcznYE7LgbM/n31Gk51P/cfANOcfr4MfCVFtHEQs7g4A19lOZj9fccuhvcVVTjVfmzrYPi6eCnEE3k5DMwy0tR3EFd4KAMjOzvD/2/fGD4UlzIw/P2Lv+qurWf49+4dOKFzR0ZQ30EcDvbw0Pn7+jV2Rf//I5hAh39bvxHMBmUCYgEL0VEmLwdJO9dQ0w7IcX/u3Qez/9y9hyIHU8siI0N9BzECcxjWQPnxg+GFhTV2PSystMv2f548BdOsOjpEG86qrwfR+/gx9R3088hRSFZ2d2VgFhMjbLCgIAOXnw+Y/WPvPuo76Ouy5Qz/f/1mYOTkZBDs78Ff4IEK0N4uBkYeHqCeXwzf1q6jvoP+AqPs88RJkBzn6sIgsmg+1pBiEhJiEJ4/h4HTxxvM/zxhEsPfp8+IrwyAvY7/xDufiUFoxjQGrgA/SIIG+v7Hjp0Mv65cBWd5VjVVBk5vLwZGLi6w/Le16xneZecyMPz7RyMHQaODryCPgbeoAFxQYs15v38zfO6fyPCpbwJJjiHPQbBySUqSgTs8jIHd2oqBWVEBXCyAcuLPw0fA6Y2UaKKKg0ZbjKMOGnUQCQ76NIjc84kJOlg0WMAekIOqoINFAw1AbqgCOegmEJsBMahK/jwADvkMtdsc5BaAAAMAr2C9yfdEe5YAAAAASUVORK5CYII=" alt="" @click="getPowerStatus">
              <img v-else-if='"error" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU5NDU5QTA0QzAwNDExRUFBNjU3RjQ1RjdFNzY1NzczIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU5NDU5QTA1QzAwNDExRUFBNjU3RjQ1RjdFNzY1NzczIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTk0NTlBMDJDMDA0MTFFQUE2NTdGNDVGN0U3NjU3NzMiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTk0NTlBMDNDMDA0MTFFQUE2NTdGNDVGN0U3NjU3NzMiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz4xPeH/AAAC+UlEQVR42uyYT0hiURTGP5+toiSigkrKzZgV/dkVGRpDQriIGKhVYIukIoukCGlbjrMxBFdBBC1qI8zSZJpFQS0sorRFyYAR9AcM0dLICrJ7LhXTMFMxWrrwwPd4XN/Fn+d8997zFNXU1IDFJ6ZvTK1MEnxsXDD9ZDIx/cpiFzmTmykPqQlKwBemz0yNArtYUgjzexDDV+GhTOkSrUIKPPNi+QSkWWSAMkAZoGeTBQFmsxkikSg9gO7u7nB8fIyioiKoVCrk5SW+4Wf970TKSkdHBxYXF1FaWgq5XA63243q6mqMj49DoVAgGAzC6/Vie3sbOzs78Pl87wdUXFyMnp4ebG1tYW9vD/v7+4jH4zxjR0dHqK+vh1Qq5dJqtXzO5uYmRkdHEQ6H//1DWfsRTyRLOTk5uLm5weTkJJRKJc/I8vIyPB4PNBoNB6utreXPUTidTphMpuQBPUJcXl5CLBZDp9Ph9PQU6+vrGBwcREtLC0KhELq6up6Zf2xsDN3d3bi6ukJDQ0NyTN3Z2YmVlRUsLS0hOzsb09PT0Ov1qKysxPn5ORwOB/+MSjg0NMThyOhkfgKhuL29TY6HhoeH0dvby+/tdjssFgvUajXm5uZgs9n4OHmjvb0d+fn5z+aenZ2hoKCA36+trSW+7EdGRp5gyJiUhaamJszOzsLlcj09FwgEeKkWFhbg9/u5ySkKCwt5qQ8PD2G1Wl+2xGseorrTMqbY2NiAwWBALBZDWVkZH29ububG/WtzI5FwQ5eXl/Msra6u4vr6OjEg8gyVgJb3wMAAh6EXg5mZGW5uWlUE/WE79aMfqEx/wkSjUUxNTSX1LHvV1LSf1NXVwWg0oqqqCm1tbXyFEUxfXx/fEJMZr5asoqKCr6Tc3NynsUgkgv7+fuzu7ib9tH/TxlhSUsKPCZlMhoODA8zPz+Pk5ORd2o+Ejo5Mg5YBygC9EegijXiiwsOfRekSPwhoglqZNIAhhgkColeBRqbvdCqkACTy8N3U1/ruBRgAiC0XrVb8HdUAAAAASUVORK5CYII=" alt="" @click="getPowerStatus">
              <img v-else-if='"not_support" === powerStatus || "timeout" === powerStatus || "waiting" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjUyRkQ4NERGQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjUyRkQ4NEUwQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTJGRDg0RERDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTJGRDg0REVDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz7viajsAAAB/klEQVR42uyYv2oiURTGv4yDgkyMlZY2CqL4AimUbGez6COolWArbMBiqyRgbanPIGxhGW3S2uwOgljYiTaGTKfi3u8yCU6xGSeZxAk7HxwLOWfmx/l3h3uWy+UglBF2I+ybsHN8rp6E3Qu7FqarJsyDsAucRkzAd2EFYZeK+Lk9IcyhyHCnmGXyiq4IpHkISFPgMflAPtB7pb41MBAIoFQqoVgsIpPJQNM0GIYBXdcxGAzQ7/ex2+0cP/dMHB17p0HpdBrtdhuJROKfPvP5HM1mE5PJ5GOBCNPr9WRGttutzMRwOMRyuUQsFkOhUEC5XIaqqjJj1WrVEZQjIJaJAMzMYrFAvV7HbDaz+KRSKXS7XUSj0ZdMsbTHls9RU/PBhGFm7GDW6zU2m430Z9yHTBkbmGKW7GBqtZr0O4xzHYjTRLFn7GCm0ylGo5ElznUgNjLFBraDOfR7jnMdiFNDcZrsYKh4PG6Jcx2IS4/iaNvBUPl83hLnOhA3MMU9YwdDYPodxrkOxKnhXuHSew0mmUyi0+lIP/o/T9tRu07U+eexzvv9HuPxWI5xMBiULwyFQvL/cDiMbDaLSqWCVquFSCQie6fRaGC1Wv1HZ5knT3v/i9EH8oG+OpDhIR5DMS+LvKKRYt5cPXoAhgw/CPSHN1fCfp2ofIb5bjL8/ivAALT7BsCqY/j2AAAAAElFTkSuQmCC" alt="" @click="getPowerStatus">
              <img v-else-if='"unknow" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU3QUYxMzIwQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU3QUYxMzIxQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTdBRjEzMUVDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTdBRjEzMUZDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz78OM8kAAAB5UlEQVR42uyWTUsbURSG35mk+ZBmkMRVXGQKFWL8AquJ0SAVFKk7f05xXf9BEaGU/gWLoqAVdeNSEz+iqMFEUyVJMXGSSr577kXEduHGOncW88I7cxgY7jP3vOcy0ue5eZD85E/kCbIL+kojr5E/ko+t9zDb5FaIEduAafIYOSzTZVYgzGMxhlkGNA7jaEIWkJmn9FqGwWQCmUAm0EvL+pyX36gqBt71o63NA0mSoGkaDg7j2I3G0Gg09AXq9Psx9n6U14XbW0h0VxQFQ6EgPG43Vn+s6wdkt9sRiQzzemNzC4fxI16rPh+mPkyio+MtdqJR5HK/9MlQu9eLV1YrCoXCAwzTeTKJPD1j8rg9+u1QsVRCbG8fNzf5v79OlmGz2Xhdq9X0A8pkMtz/KhQcRIvTiWq1ist0Wv8pe6zRyAi6u7v4dLFAl8tlcUBdgU4Ow9q0tLyCdPqnuIPRYrEgPBR6mLjnwPwXIEVx8SCzVp2cnok9qfnEFUtY+L7IgZrNpnggp8OBvt4e/L67QyabRb1eFwsUoECrqo/XZ4kELi4uxWYomUqhUqnwEzqbzYlv2dXVNb58/Wb+oJlAJtBTQJqBeIoMaM1AQKsMaIacNwAMY5hhQHFymLwgqH3a/dqMIf5HgAEA8wqfDfdjEPQAAAAASUVORK5CYII=" alt="" @click="getPowerStatus">
              <img v-else-if='"operation" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjUyRkQ4NERGQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjUyRkQ4NEUwQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTJGRDg0RERDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTJGRDg0REVDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz7viajsAAAB/klEQVR42uyYv2oiURTGv4yDgkyMlZY2CqL4AimUbGez6COolWArbMBiqyRgbanPIGxhGW3S2uwOgljYiTaGTKfi3u8yCU6xGSeZxAk7HxwLOWfmx/l3h3uWy+UglBF2I+ybsHN8rp6E3Qu7FqarJsyDsAucRkzAd2EFYZeK+Lk9IcyhyHCnmGXyiq4IpHkISFPgMflAPtB7pb41MBAIoFQqoVgsIpPJQNM0GIYBXdcxGAzQ7/ex2+0cP/dMHB17p0HpdBrtdhuJROKfPvP5HM1mE5PJ5GOBCNPr9WRGttutzMRwOMRyuUQsFkOhUEC5XIaqqjJj1WrVEZQjIJaJAMzMYrFAvV7HbDaz+KRSKXS7XUSj0ZdMsbTHls9RU/PBhGFm7GDW6zU2m430Z9yHTBkbmGKW7GBqtZr0O4xzHYjTRLFn7GCm0ylGo5ElznUgNjLFBraDOfR7jnMdiFNDcZrsYKh4PG6Jcx2IS4/iaNvBUPl83hLnOhA3MMU9YwdDYPodxrkOxKnhXuHSew0mmUyi0+lIP/o/T9tRu07U+eexzvv9HuPxWI5xMBiULwyFQvL/cDiMbDaLSqWCVquFSCQie6fRaGC1Wv1HZ5knT3v/i9EH8oG+OpDhIR5DMS+LvKKRYt5cPXoAhgw/CPSHN1fCfp2ofIb5bjL8/ivAALT7BsCqY/j2AAAAAElFTkSuQmCC" alt="" @click="getPowerStatus">
              <i v-else-if='"cold_migrate" === powerStatus' class="iconfont icon-shujuqianyi" style="color: #009944; font-size: 30px" @click="getPowerStatus"></i>
              <i v-else-if='"hot_migrate" === powerStatus' class="iconfont icon-shujuqianyi" style="color: #ff6a00; font-size: 30px" @click="getPowerStatus"></i>
              <img v-else class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU3QUYxMzIwQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU3QUYxMzIxQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTdBRjEzMUVDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTdBRjEzMUZDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz78OM8kAAAB5UlEQVR42uyWTUsbURSG35mk+ZBmkMRVXGQKFWL8AquJ0SAVFKk7f05xXf9BEaGU/gWLoqAVdeNSEz+iqMFEUyVJMXGSSr577kXEduHGOncW88I7cxgY7jP3vOcy0ue5eZD85E/kCbIL+kojr5E/ko+t9zDb5FaIEduAafIYOSzTZVYgzGMxhlkGNA7jaEIWkJmn9FqGwWQCmUAm0EvL+pyX36gqBt71o63NA0mSoGkaDg7j2I3G0Gg09AXq9Psx9n6U14XbW0h0VxQFQ6EgPG43Vn+s6wdkt9sRiQzzemNzC4fxI16rPh+mPkyio+MtdqJR5HK/9MlQu9eLV1YrCoXCAwzTeTKJPD1j8rg9+u1QsVRCbG8fNzf5v79OlmGz2Xhdq9X0A8pkMtz/KhQcRIvTiWq1ist0Wv8pe6zRyAi6u7v4dLFAl8tlcUBdgU4Ow9q0tLyCdPqnuIPRYrEgPBR6mLjnwPwXIEVx8SCzVp2cnok9qfnEFUtY+L7IgZrNpnggp8OBvt4e/L67QyabRb1eFwsUoECrqo/XZ4kELi4uxWYomUqhUqnwEzqbzYlv2dXVNb58/Wb+oJlAJtBTQJqBeIoMaM1AQKsMaIacNwAMY5hhQHFymLwgqH3a/dqMIf5HgAEA8wqfDfdjEPQAAAAASUVORK5CYII=" alt="" @click="getPowerStatus">
            </el-tooltip>
          </div>
          <div v-if="powerLoading" class="ml-20">
            <i class="el-icon-loading" style="font-size: 30px"></i>
          </div>
        </el-col>
        <el-col v-else class="reinstall" :xs="24" :sm="9" :md="9">
          <template v-if="reinstallProgress">
            <el-popover placement="right" width="400" trigger="hover">
              <el-row>
                <template>
                  <el-col :span="24">&#32;{{ $lang.rate_of_progress }}：{{ reinstallObj.progress ? reinstallObj.progress + "%" : "" }}&#32;</el-col>
                  <el-col :span="24">{{ $lang.operate }}：{{ reinstallObj.info }}</el-col>
                  <el-col :span="24">{{ reinstallObj.reinstall_msg }}</el-col>
                  <el-col :span="24">{{ $lang.at_present }}：{{ reinstallObj.step }}</el-col>
                  <el-button style="margin-top: 5px" type="primary" size="mini" @click="productCancelTask">&#32;{{ reinstallObj.cancel || $lang.cancel_reload_crack }}&#32;</el-button>
                </template>
              </el-row>
              <span style="font-size: 12px" slot="reference">&#32;{{ $lang.accord_detail }}&#32;</span>
            </el-popover>
            <el-col class="mr-10" :span="10">
              <el-progress :stroke-width="16" :show-text="false" color="#66c33a" :percentage="parseInt(reinstallObj.progress)"></el-progress>
            </el-col>
          </template>
          <div v-if="pageData.module_power_status &amp;&amp; !powerLoading" class="mr-10">
            <img v-if='"Suspended" === formData.domainstatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOkJDNkI2MDRGQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOkJDNkI2MDUwQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6QkM2QjYwNERDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6QkM2QjYwNEVDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz5MSOHKAAABHUlEQVR42uyXMW6DQBREvxENFCEFDTWKaaBEoY58gtyAG1BGHMBOyQUQHWUOEHEBH8HKFSgiO4IymR9Z1korWaawWVl/pFmt/gziid2GRZIkBD3B7/AKfqDbag938Bv8ZWNZwlv4keYRf4BX+AXOLCybGWFUMcPaOh6TKVpZM9yZs8dnkWESIAESoCAIqK5ratuWoijScp5xxh3uXh0oz3NK05TiOKaiKLScZ5xxh7tXB3Jd97T3fV/L1ZnalUstQAIkQAIkQKYADcNw2vd9r+XqTO1eKnvqA03TUBiG5DgOVVWl5TzzPI/GcfzvTtUCv9K/cocE6N6A9gbx/DBQZxDQJwOV8LcBMMxQMtAOzuAP+DADyOH47mdm+RNgAGI/PIPpVU2sAAAAAElFTkSuQmCC" alt="">
            <el-tooltip v-else class="item" effect="light" :content="powerInfo.des" placement="top">
              <img v-if='"on" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjRDODFDNTE5QzAwNDExRUFBQkRGRDE5REU4NTMwQzI0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjRDODFDNTFBQzAwNDExRUFBQkRGRDE5REU4NTMwQzI0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NEM4MUM1MTdDMDA0MTFFQUFCREZEMTlERTg1MzBDMjQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NEM4MUM1MThDMDA0MTFFQUFCREZEMTlERTg1MzBDMjQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz4o4YCrAAABr0lEQVR42mK031/AAAQaQNwGxC5AzMtAX/AZiPcAcTUQX2cBEppAfAyIBRgGBoACIBCIHYHYiglItA6gY5AByA1tIAe5Mgwe4AJyEM8gchAPE8MgA6MOGnUQ3R0kwMrDkKMSwOAkZkgTB7GQqiFA2oYhRMYezDYT0mSYcHsNw4+/vwYuhHhYOOFsDwlThtnGxQxK3JID56Bvf3+g8GW5xBhmGBcxeEtaDIyD/v3/jyHGxsTCUKoezlCtGcPAycw+eHKZq7gxwyxgaKnwSA+ebA+KwulGBQx+UlaDpxxiBUZhkVoog4OoweAqGP8z/Kd9OUQM+PXvD8OUO+sZDr6+SHsHoWd7dPD42yuG+qsLGO59fU6fkhpbtoeBnS9OA0vutQzf//6kX9WBDYCqDpBDdrw4Rf+6DB3cB0ZNw9WFDA+/vRyYyvXrn+9w9tbnJxgm3V7H8PPf74Gr7fe+OscgzM7H8ODrS4Yjby4PfPMDlKWXPNwz2mIcddCog0hx0JdB5J4vIAftGUQO2gNyUBUQfxgEjgG5oQrkoOtADGpvbmKADK/RG3yG2g1yw3WAAAMAvMJz/MS/Fh8AAAAASUVORK5CYII=" alt="" @click="getStatus">
              <img v-else-if='"off" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjRGNkFCMUQwQzAwNDExRUFBMERGQ0QwNjRDNzIwQkM0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjRGNkFCMUQxQzAwNDExRUFBMERGQ0QwNjRDNzIwQkM0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NEY2QUIxQ0VDMDA0MTFFQUEwREZDRDA2NEM3MjBCQzQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NEY2QUIxQ0ZDMDA0MTFFQUEwREZDRDA2NEM3MjBCQzQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz5FK+6dAAAClklEQVR42mJ8LCrJAASqQNwBxC5AzMdAX/AJiPcAcQUQ32YEOkgNyDgJxAIMAws+ALEFE5BoHwSOYYC6oY0JGk2DBbgwDUCawQf4mBgGGRh10KiDBtxBjKysDCKrV4AxiE1/BzEyMrDb2jAwi4qCucwSEgwc9nZgzKKiAhGTBIo5OwEZzDR2ENAxgt2dDKJrVzEIL5yHKc8MMU540QIGkeVLGIRnTiPZUSQ5iDcznYE7LgbM/n31Gk51P/cfANOcfr4MfCVFtHEQs7g4A19lOZj9fccuhvcVVTjVfmzrYPi6eCnEE3k5DMwy0tR3EFd4KAMjOzvD/2/fGD4UlzIw/P2Lv+qurWf49+4dOKFzR0ZQ30EcDvbw0Pn7+jV2Rf//I5hAh39bvxHMBmUCYgEL0VEmLwdJO9dQ0w7IcX/u3Qez/9y9hyIHU8siI0N9BzECcxjWQPnxg+GFhTV2PSystMv2f548BdOsOjpEG86qrwfR+/gx9R3088hRSFZ2d2VgFhMjbLCgIAOXnw+Y/WPvPuo76Ouy5Qz/f/1mYOTkZBDs78Ff4IEK0N4uBkYeHqCeXwzf1q6jvoP+AqPs88RJkBzn6sIgsmg+1pBiEhJiEJ4/h4HTxxvM/zxhEsPfp8+IrwyAvY7/xDufiUFoxjQGrgA/SIIG+v7Hjp0Mv65cBWd5VjVVBk5vLwZGLi6w/Le16xneZecyMPz7RyMHQaODryCPgbeoAFxQYs15v38zfO6fyPCpbwJJjiHPQbBySUqSgTs8jIHd2oqBWVEBXCyAcuLPw0fA6Y2UaKKKg0ZbjKMOGnUQCQ76NIjc84kJOlg0WMAekIOqoINFAw1AbqgCOegmEJsBMahK/jwADvkMtdsc5BaAAAMAr2C9yfdEe5YAAAAASUVORK5CYII=" alt="" @click="getStatus">
              <img v-else-if='"error" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU5NDU5QTA0QzAwNDExRUFBNjU3RjQ1RjdFNzY1NzczIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU5NDU5QTA1QzAwNDExRUFBNjU3RjQ1RjdFNzY1NzczIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTk0NTlBMDJDMDA0MTFFQUE2NTdGNDVGN0U3NjU3NzMiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTk0NTlBMDNDMDA0MTFFQUE2NTdGNDVGN0U3NjU3NzMiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz4xPeH/AAAC+UlEQVR42uyYT0hiURTGP5+toiSigkrKzZgV/dkVGRpDQriIGKhVYIukIoukCGlbjrMxBFdBBC1qI8zSZJpFQS0sorRFyYAR9AcM0dLICrJ7LhXTMFMxWrrwwPd4XN/Fn+d8997zFNXU1IDFJ6ZvTK1MEnxsXDD9ZDIx/cpiFzmTmykPqQlKwBemz0yNArtYUgjzexDDV+GhTOkSrUIKPPNi+QSkWWSAMkAZoGeTBQFmsxkikSg9gO7u7nB8fIyioiKoVCrk5SW+4Wf970TKSkdHBxYXF1FaWgq5XA63243q6mqMj49DoVAgGAzC6/Vie3sbOzs78Pl87wdUXFyMnp4ebG1tYW9vD/v7+4jH4zxjR0dHqK+vh1Qq5dJqtXzO5uYmRkdHEQ6H//1DWfsRTyRLOTk5uLm5weTkJJRKJc/I8vIyPB4PNBoNB6utreXPUTidTphMpuQBPUJcXl5CLBZDp9Ph9PQU6+vrGBwcREtLC0KhELq6up6Zf2xsDN3d3bi6ukJDQ0NyTN3Z2YmVlRUsLS0hOzsb09PT0Ov1qKysxPn5ORwOB/+MSjg0NMThyOhkfgKhuL29TY6HhoeH0dvby+/tdjssFgvUajXm5uZgs9n4OHmjvb0d+fn5z+aenZ2hoKCA36+trSW+7EdGRp5gyJiUhaamJszOzsLlcj09FwgEeKkWFhbg9/u5ySkKCwt5qQ8PD2G1Wl+2xGseorrTMqbY2NiAwWBALBZDWVkZH29ububG/WtzI5FwQ5eXl/Msra6u4vr6OjEg8gyVgJb3wMAAh6EXg5mZGW5uWlUE/WE79aMfqEx/wkSjUUxNTSX1LHvV1LSf1NXVwWg0oqqqCm1tbXyFEUxfXx/fEJMZr5asoqKCr6Tc3NynsUgkgv7+fuzu7ib9tH/TxlhSUsKPCZlMhoODA8zPz+Pk5ORd2o+Ejo5Mg5YBygC9EegijXiiwsOfRekSPwhoglqZNIAhhgkColeBRqbvdCqkACTy8N3U1/ruBRgAiC0XrVb8HdUAAAAASUVORK5CYII=" alt="" @click="getStatus">
              <img v-else-if='"not_support" === powerStatus || "timeout" === powerStatus || "waiting" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjUyRkQ4NERGQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjUyRkQ4NEUwQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTJGRDg0RERDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTJGRDg0REVDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz7viajsAAAB/klEQVR42uyYv2oiURTGv4yDgkyMlZY2CqL4AimUbGez6COolWArbMBiqyRgbanPIGxhGW3S2uwOgljYiTaGTKfi3u8yCU6xGSeZxAk7HxwLOWfmx/l3h3uWy+UglBF2I+ybsHN8rp6E3Qu7FqarJsyDsAucRkzAd2EFYZeK+Lk9IcyhyHCnmGXyiq4IpHkISFPgMflAPtB7pb41MBAIoFQqoVgsIpPJQNM0GIYBXdcxGAzQ7/ex2+0cP/dMHB17p0HpdBrtdhuJROKfPvP5HM1mE5PJ5GOBCNPr9WRGttutzMRwOMRyuUQsFkOhUEC5XIaqqjJj1WrVEZQjIJaJAMzMYrFAvV7HbDaz+KRSKXS7XUSj0ZdMsbTHls9RU/PBhGFm7GDW6zU2m430Z9yHTBkbmGKW7GBqtZr0O4xzHYjTRLFn7GCm0ylGo5ElznUgNjLFBraDOfR7jnMdiFNDcZrsYKh4PG6Jcx2IS4/iaNvBUPl83hLnOhA3MMU9YwdDYPodxrkOxKnhXuHSew0mmUyi0+lIP/o/T9tRu07U+eexzvv9HuPxWI5xMBiULwyFQvL/cDiMbDaLSqWCVquFSCQie6fRaGC1Wv1HZ5knT3v/i9EH8oG+OpDhIR5DMS+LvKKRYt5cPXoAhgw/CPSHN1fCfp2ofIb5bjL8/ivAALT7BsCqY/j2AAAAAElFTkSuQmCC" alt="" @click="getStatus">
              <img v-else-if='"unknow" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU3QUYxMzIwQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU3QUYxMzIxQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTdBRjEzMUVDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTdBRjEzMUZDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz78OM8kAAAB5UlEQVR42uyWTUsbURSG35mk+ZBmkMRVXGQKFWL8AquJ0SAVFKk7f05xXf9BEaGU/gWLoqAVdeNSEz+iqMFEUyVJMXGSSr577kXEduHGOncW88I7cxgY7jP3vOcy0ue5eZD85E/kCbIL+kojr5E/ko+t9zDb5FaIEduAafIYOSzTZVYgzGMxhlkGNA7jaEIWkJmn9FqGwWQCmUAm0EvL+pyX36gqBt71o63NA0mSoGkaDg7j2I3G0Gg09AXq9Psx9n6U14XbW0h0VxQFQ6EgPG43Vn+s6wdkt9sRiQzzemNzC4fxI16rPh+mPkyio+MtdqJR5HK/9MlQu9eLV1YrCoXCAwzTeTKJPD1j8rg9+u1QsVRCbG8fNzf5v79OlmGz2Xhdq9X0A8pkMtz/KhQcRIvTiWq1ist0Wv8pe6zRyAi6u7v4dLFAl8tlcUBdgU4Ow9q0tLyCdPqnuIPRYrEgPBR6mLjnwPwXIEVx8SCzVp2cnok9qfnEFUtY+L7IgZrNpnggp8OBvt4e/L67QyabRb1eFwsUoECrqo/XZ4kELi4uxWYomUqhUqnwEzqbzYlv2dXVNb58/Wb+oJlAJtBTQJqBeIoMaM1AQKsMaIacNwAMY5hhQHFymLwgqH3a/dqMIf5HgAEA8wqfDfdjEPQAAAAASUVORK5CYII=" alt="" @click="getStatus">
              <img v-else-if='"operation" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjUyRkQ4NERGQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjUyRkQ4NEUwQzAwNDExRUFBNjVGRTM2NUJDNkNDMjFGIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTJGRDg0RERDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTJGRDg0REVDMDA0MTFFQUE2NUZFMzY1QkM2Q0MyMUYiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz7viajsAAAB/klEQVR42uyYv2oiURTGv4yDgkyMlZY2CqL4AimUbGez6COolWArbMBiqyRgbanPIGxhGW3S2uwOgljYiTaGTKfi3u8yCU6xGSeZxAk7HxwLOWfmx/l3h3uWy+UglBF2I+ybsHN8rp6E3Qu7FqarJsyDsAucRkzAd2EFYZeK+Lk9IcyhyHCnmGXyiq4IpHkISFPgMflAPtB7pb41MBAIoFQqoVgsIpPJQNM0GIYBXdcxGAzQ7/ex2+0cP/dMHB17p0HpdBrtdhuJROKfPvP5HM1mE5PJ5GOBCNPr9WRGttutzMRwOMRyuUQsFkOhUEC5XIaqqjJj1WrVEZQjIJaJAMzMYrFAvV7HbDaz+KRSKXS7XUSj0ZdMsbTHls9RU/PBhGFm7GDW6zU2m430Z9yHTBkbmGKW7GBqtZr0O4xzHYjTRLFn7GCm0ylGo5ElznUgNjLFBraDOfR7jnMdiFNDcZrsYKh4PG6Jcx2IS4/iaNvBUPl83hLnOhA3MMU9YwdDYPodxrkOxKnhXuHSew0mmUyi0+lIP/o/T9tRu07U+eexzvv9HuPxWI5xMBiULwyFQvL/cDiMbDaLSqWCVquFSCQie6fRaGC1Wv1HZ5knT3v/i9EH8oG+OpDhIR5DMS+LvKKRYt5cPXoAhgw/CPSHN1fCfp2ofIb5bjL8/ivAALT7BsCqY/j2AAAAAElFTkSuQmCC" alt="" @click="getStatus">
              <img v-else-if='"suspend" === powerStatus' class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOkJDNkI2MDRGQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOkJDNkI2MDUwQzFBRDExRUE5OTZDQjk2RjA0NEQwNDVDIj4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6QkM2QjYwNERDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6QkM2QjYwNEVDMUFEMTFFQTk5NkNCOTZGMDQ0RDA0NUMiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz5MSOHKAAABHUlEQVR42uyXMW6DQBREvxENFCEFDTWKaaBEoY58gtyAG1BGHMBOyQUQHWUOEHEBH8HKFSgiO4IymR9Z1korWaawWVl/pFmt/gziid2GRZIkBD3B7/AKfqDbag938Bv8ZWNZwlv4keYRf4BX+AXOLCybGWFUMcPaOh6TKVpZM9yZs8dnkWESIAESoCAIqK5ratuWoijScp5xxh3uXh0oz3NK05TiOKaiKLScZ5xxh7tXB3Jd97T3fV/L1ZnalUstQAIkQAIkQKYADcNw2vd9r+XqTO1eKnvqA03TUBiG5DgOVVWl5TzzPI/GcfzvTtUCv9K/cocE6N6A9gbx/DBQZxDQJwOV8LcBMMxQMtAOzuAP+DADyOH47mdm+RNgAGI/PIPpVU2sAAAAAElFTkSuQmCC" alt="" @click="getStatus">
              <i v-else-if='"process" === powerStatus' class="el-icon-loading" style="font-size: 30px" @click="getStatus"></i>
              <i v-else-if='"cold_migrate" === powerStatus' class="iconfont icon-shujuqianyi" style="color: #009944; font-size: 30px" @click="getStatus"></i>
              <i v-else-if='"hot_migrate" === powerStatus' class="iconfont icon-shujuqianyi" style="color: #ff6a00; font-size: 30px" @click="getStatus"></i>
              <img v-else class="cursor-pointer" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACQAAAAkCAYAAADhAJiYAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1MOmNvbS5hZG9iZS54bXAAAAAAADw/eHBhY2tldCBiZWdpbj0i77u/IiBpZD0iVzVNME1wQ2VoaUh6cmVTek5UY3prYzlkIj8+IDx4OnhtcG1ldGEgeG1sbnM6eD0iYWRvYmU6bnM6bWV0YS8iIHg6eG1wdGs9IkFkb2JlIFhNUCBDb3JlIDUuNi1jMTQ1IDc5LjE2MzQ5OSwgMjAxOC8wOC8xMy0xNjo0MDoyMiAgICAgICAgIj4gPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4gPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wPSJodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvIiB4bWxuczp4bXBNTT0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLyIgeG1sbnM6c3RSZWY9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9zVHlwZS9SZXNvdXJjZVJlZiMiIHhtcDpDcmVhdG9yVG9vbD0iQWRvYmUgUGhvdG9zaG9wIENDIDIwMTkgKFdpbmRvd3MpIiB4bXBNTTpJbnN0YW5jZUlEPSJ4bXAuaWlkOjU3QUYxMzIwQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0IiB4bXBNTTpEb2N1bWVudElEPSJ4bXAuZGlkOjU3QUYxMzIxQzAwNDExRUE4NjNFRDQ4ODJEMzY5MzU0Ij4gPHhtcE1NOkRlcml2ZWRGcm9tIHN0UmVmOmluc3RhbmNlSUQ9InhtcC5paWQ6NTdBRjEzMUVDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiIHN0UmVmOmRvY3VtZW50SUQ9InhtcC5kaWQ6NTdBRjEzMUZDMDA0MTFFQTg2M0VENDg4MkQzNjkzNTQiLz4gPC9yZGY6RGVzY3JpcHRpb24+IDwvcmRmOlJERj4gPC94OnhtcG1ldGE+IDw/eHBhY2tldCBlbmQ9InIiPz78OM8kAAAB5UlEQVR42uyWTUsbURSG35mk+ZBmkMRVXGQKFWL8AquJ0SAVFKk7f05xXf9BEaGU/gWLoqAVdeNSEz+iqMFEUyVJMXGSSr577kXEduHGOncW88I7cxgY7jP3vOcy0ue5eZD85E/kCbIL+kojr5E/ko+t9zDb5FaIEduAafIYOSzTZVYgzGMxhlkGNA7jaEIWkJmn9FqGwWQCmUAm0EvL+pyX36gqBt71o63NA0mSoGkaDg7j2I3G0Gg09AXq9Psx9n6U14XbW0h0VxQFQ6EgPG43Vn+s6wdkt9sRiQzzemNzC4fxI16rPh+mPkyio+MtdqJR5HK/9MlQu9eLV1YrCoXCAwzTeTKJPD1j8rg9+u1QsVRCbG8fNzf5v79OlmGz2Xhdq9X0A8pkMtz/KhQcRIvTiWq1ist0Wv8pe6zRyAi6u7v4dLFAl8tlcUBdgU4Ow9q0tLyCdPqnuIPRYrEgPBR6mLjnwPwXIEVx8SCzVp2cnok9qfnEFUtY+L7IgZrNpnggp8OBvt4e/L67QyabRb1eFwsUoECrqo/XZ4kELi4uxWYomUqhUqnwEzqbzYlv2dXVNb58/Wb+oJlAJtBTQJqBeIoMaM1AQKsMaIacNwAMY5hhQHFymLwgqH3a/dqMIf5HgAEA8wqfDfdjEPQAAAAASUVORK5CYII=" alt="" @click="getStatus">
            </el-tooltip>
          </div>
          <el-tooltip v-if='powerLoading &amp;&amp; (formData.serverid || "zjmf_api" === product.api_type)' class="mr-10" effect="light" :content="powerInfo.des || $lang.loading" placement="top">
            <i class="el-icon-loading" style="font-size: 30px"></i>
          </el-tooltip>
        </el-col>
      </el-row>
      <template>
        <el-col class="mt-10 from_adaptation" :span="24">
          <div class="wrapper__from h40 mb-20" :data-title="$lang.product">
            <div class="product_btnGroup">
              <el-button size="small" :disabled="!hid" @click="searchWork">{{ $lang.work_order }}</el-button>
              <el-button size="small" @click="sendMsgVisible = true">{{ $lang.send_message }}</el-button>
              <el-button size="small" @click="diaVisible = true">{{ $lang.transfer_products_services }}</el-button>
            </div>
            <el-row class="max-1200 ml-23">
              <el-form-item class="fixSelcet" :label='$lang.order_form + "#"' prop="orderid">
                <el-input class="w-fixed mr-5" size="small" disabled="" v-model="formData.orderid">
                  <el-button :style='{   backgroundColor: "#2e53e9",   color: "#fff" }' slot="append" size="small" type="primary" @click="showOrderDetail">{{ $lang.select_order }}</el-button>
                </el-input>
              </el-form-item>
              <el-form-item :label="$lang.good_serve" prop="productid">
                <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_product_name" clearable="" v-model="formData.productid">
                  <el-option-group v-for="t in productidOptions" :key='"group" + t.id' :label="t.name">
                    <el-option v-for="(t, a) in t.product" :key='"pro" + a' :label="t.name" :value="t.id">
                      <div style="display: flex; justify-content: space-between">
                        <span>{{ t.name }}</span>
                        <span class="second-row">{{ t.type }}</span>
                      </div>
                    </el-option>
                  </el-option-group>
                </el-select>
              </el-form-item>
              <template>
                <el-form-item v-if="isManual" :label="$lang.supplier">
                  <el-input size="small" disabled="" v-model="manualInfo.name"></el-input>
                </el-form-item>
                <el-form-item v-else :label="$lang.interface" prop="serverid">
                  <el-input v-if='"zjmf_api" === product.api_type' :style='{   width: "200px" }' size="small" disabled="" v-model="zjmf_api.name"></el-input>
                  <el-select v-else :style='{   width: "200px" }' size="small" clearable="" v-model="formData.serverid">
                    <el-option v-for="(e, t) in serverOptions" :key='"server" + t' :label="e.name" :value="e.id"></el-option>
                  </el-select>
                </el-form-item>
              </template>
              <el-form-item :label="$lang.ip_address" prop="dedicatedip">
                <el-input :style='{   width: "220px" }' size="small" :placeholder="$lang.enter_IP_address" v-model="formData.dedicatedip"></el-input>
                <span style="margin: 0 5px">:</span>
                <el-input-number class="mr-5" style="width: 67px" size="small" :controls="false" :precision="0" v-model="formData.port"></el-input-number>
                <el-tooltip v-if='"dcim" === productType &amp;&amp; "bms" !== product.config_option1 &amp;&amp; dcimId !== $lang.no' :content="os" placement="top" effect="light">
                  <img v-if="osSvg" style="width: 36px; height: 36px; cursor: pointer" :src='"/upload/common/system/" + osSvg + ".svg"' alt="">
                </el-tooltip>
                <div v-else style="display: flex">
                  <el-tooltip v-if='formData.serverid || "zjmf_api" === product.api_type' :content="os" placement="top" effect="light">
                    <img v-if="osSvg" style="width: 36px; height: 36px; cursor: pointer" :src='"/upload/common/system/" + osSvg + ".svg"' alt="">
                  </el-tooltip>
                </div>
              </el-form-item>
              <el-form-item :label="$lang.user_name" prop="username">
                <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_name" clearable="" v-model="formData.username"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.password" prop="password">
                <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_host_password" clearable="" v-model="formData.password"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.other_IP" prop="assignedips">
                <el-input :style="{   width: areaWidth }" size="small" type="textarea" :placeholder="$lang.use_English_half" :autosize="{   minRows: 1,   maxRows: 4 }" v-model="formData.assignedips"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.host_name" prop="domain">
                <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_host_name" clearable="" v-model="formData.domain"></el-input>
              </el-form-item>
              <template v-if='"dcim" === productType &amp;&amp; "bms" !== product.config_option1'>
                <el-form-item :label="$lang.interface_command">
                  <div>
                    <el-button v-if='"on" === dcim.auth.create' size="small" :loading="createLoading" @click='defaultHandleClick("create")'>{{ $lang.opening }}</el-button>
                    <el-button v-if='"on" === dcim.auth.suspend' size="small" @click="pauseDialogVisible = true">&#32;{{ $lang.pause }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.suspend' size="small" :loading="unsuspendLoading" @click='defaultHandleClick("unsuspend")'>{{ $lang.remove_suspended }}</el-button>
                    <el-button v-if='"on" === dcim.auth.terminate' size="small" :loading="terminateLoading" type="danger" @click='defaultHandleClick("terminate")'>&#32;{{ $lang.delete }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.on' size="small" :loading="onLoading" @click="onHandleClick">&#32;{{ $lang.starting_up }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.off' size="small" :loading="offLoading" @click="offHandleClick">&#32;{{ $lang.shutdown }}</el-button>
                    <el-button v-if='"on" === dcim.auth.reboot' size="small" :loading="rebootLoading" @click="rebootHandleClick">{{ $lang.restart }}</el-button>
                    <el-button v-if='"on" === dcim.auth.bmc' size="small" :loading="bmcLoading" @click="bmcHandleClick">&#32;{{ $lang.reset_BMC }}</el-button>
                    <el-button v-if='"on" === dcim.auth.kvm' size="small" :loading="kvmLoading" @click="kvmHandleClick"> kvm</el-button>
                    <el-button v-if='"on" === dcim.auth.ikvm' size="small" :loading="ikvmLoading" @click="ikvmHandleClick">ikvm</el-button>
                    <el-button v-if='"on" === dcim.auth.vnc' size="small" @click="vncHandleClick">vnc</el-button>
                    <el-button v-if='"on" === dcim.auth.reinstall' size="small" @click="reinstallHandleClick">&#32;{{ $lang.reinstall_the_system }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.rescue' size="small" @click="rescueHandleClick">&#32;{{ $lang.rescue_system }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.crack_pass' size="small" @click="crackPassHandleClick">&#32;{{ $lang.cracking_password }}&#32;</el-button>
                    <el-button v-if='"on" === dcim.auth.sync' size="small" @click="syncInfoClick">{{ $lang.get_info }}&#32;</el-button>
                  </div>
                </el-form-item>
              </template>
              <el-form-item :label="$lang.customer_remark" prop="remark">
                <el-input :style="{   width: areaWidth }" size="small" disabled="" type="textarea" :autosize="{   minRows: 1,   maxRows: 4 }" v-model="formData.remark"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.admin_remark" prop="notes">
                <el-input :style="{   width: areaWidth }" size="small" type="textarea" :placeholder="$lang.enter_admin_remark" :autosize="{   minRows: 1,   maxRows: 4 }" v-model="formData.notes"></el-input>
              </el-form-item>
              <template v-if="isManual">
                <el-form-item :label="$lang.product_ID">
                  <el-input size="small" readonly="" v-model="manualProductId"></el-input>
                  <el-button size="small" type="primary" @click="openDistribution">&#32;{{ manualProductId ? $lang.manage : $lang.distribution }}&#32;</el-button>
                </el-form-item>
              </template>
              <template v-if='"dcim" === productType &amp;&amp; "zjmf_api" !== product.api_type'>
                <el-form-item :label="$lang.bare_metal_ID">
                  <el-input class="mr-10" style="width: 68px" size="small" v-model="dcimId"></el-input>
                  <el-button v-if='dcimId === $lang.no &amp;&amp; "bms" !== product.config_option1' size="small" type="primary" @click="dcimAssignDialog = true">&#32;{{ $lang.distribution }}</el-button>
                  <div v-if="dcimId !== $lang.no">
                    <el-button size="small" type="primary">
                      <a class="dcim_a" :style='{   color: "#fff!important" }' :href='dcim ? dcim.url : ""' target="blank">{{ $lang.manage }}</a>
                    </el-button>
                    <el-button v-if='"bms" !== product.config_option1' size="small" @click="setFree">
                      <a class="dcim_a">{{ $lang.free }}</a>
                    </el-button>
                  </div>
                </el-form-item>
              </template>
              <template v-if='"dcimcloud" === productType || "zjmf_api" === product.api_type'>
                <el-form-item class="fixSelcet" :label='"zjmf_api" === product.api_type ? $lang.upstream_product_ID : $lang.cloud_host_ID'>
                  <el-input class="w-fixed mr-5" style="width: 68px" size="small" v-model="dcimId">
                    <el-button v-if='"zjmf_api" !== product.api_type &amp;&amp; dcimId !== $lang.no' :style='{   backgroundColor: "#2e53e9" }' slot="append" size="small" type="primary">
                      <a class="dcim_a" :style='{   color: "#fff!important" }' :href='dcim ? dcim.url : ""' target="blank">{{ $lang.manage }}</a>
                    </el-button>
                  </el-input>
                </el-form-item>
              </template>
              <template v-if='"dcim" !== productType &amp;&amp; module_buttons.length || "dcim" === productType &amp;&amp; "bms" === product.config_option1'>
                <el-form-item :label="$lang.interface_command">
                  <div>
                    <el-button v-for="(t, a) in module_buttons" :key="a" size="small" :loading="t.loading" :type='"terminate" === t.func ? "danger" : ""' @click="moduleButtonClick(t)">{{ t.name }}</el-button>
                  </div>
                </el-form-item>
              </template>
            </el-row>
          </div>
        </el-col>
      </template>
      <template>
        <el-col :span="24">
          <div class="wrapper__from h40 mb-20" :data-title="$lang.finance">
            <div class="product_btnGroup">
              <el-button size="small" :disabled="!hid" @click="searchFlow">{{ $lang.deal_flow }}</el-button>
              <el-button size="small" :disabled="!hid" @click="searchBill">{{ $lang.bill }}</el-button>
            </div>
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.order_time" prop="regdate">
                <el-date-picker :style='{   width: "200px" }' type="datetime" size="small" value-format="timestamp" :placeholder="$lang.select_order_time" clearable="" v-model="regdateCus"></el-date-picker>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.regdate ? $moment(1e3 * upstream_host.regdate).format("YYYY-MM-DD") : "" }}</span>
              </el-form-item>
              <el-form-item class="fixSelcet" :label="$lang.down_payment_amount" prop="firstpaymentamount">
                <el-input-number :style='{   width: "200px" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_down_payment_amount" clearable="" v-model="formData.firstpaymentamount"></el-input-number>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.firstpaymentamount_desc }}</span>
              </el-form-item>
              <el-form-item :label="$lang.payment_term" prop="payment">
                <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="formData.payment">
                  <el-option v-for="(e, t) in paymentOptions" :key='"payment" + t' :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
                </el-select>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.payment_zh }}</span>
              </el-form-item>
              <el-form-item :label="$lang.expire_date" prop="nextduedate">
                <el-date-picker v-if='"free" !== pageData.host_data.billingcycle &amp;&amp; "onetime" !== pageData.host_data.billingcycle' :style='{   width: "200px" }' type="datetime" size="small" value-format="timestamp" :placeholder="$lang.enter_next_expire_date" clearable="" v-model="nextduedateCus"></el-date-picker>
                <span v-if='"free" === pageData.host_data.billingcycle || "onetime" === pageData.host_data.billingcycle'>N/A</span>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.nextduedate ? $moment(1e3 * upstream_host.nextduedate).format("YYYY-MM-DD") : "" }}</span>
              </el-form-item>
              <el-form-item class="fixSelcet" :label="$lang.renewal_amount" prop="amount">
                <el-input-number :style='{   width: "200px" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_renewal_amount" clearable="" v-model="formData.amount"></el-input-number>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.amount_desc }}</span>
              </el-form-item>
              <el-form-item class="fixSelcet" :label="$lang.balance_renewed" prop="initiative_renew">
                <el-switch :disabled="autoXfDis" :active-value="1" :inactive-value="0" v-model="formData.initiative_renew"></el-switch>
                <div class="wrapper_div"></div>
              </el-form-item>
              <el-form-item class="fixSelcet" :label="$lang.payment_period" prop="billingcycle">
                <el-select class="mr-5" :style='{   width: " 140px" }' size="small" :placeholder="$lang.select_payment_period" clearable="" @change="cycleChange" v-model="formData.billingcycle">
                  <el-option v-for="(e, t) in billingcycleOptions" :key='"cycle" + t' :label="e.billingcycle_zh" :value="e.billingcycle"></el-option>
                </el-select>
                <el-button v-if="renewShow" size="mini" type="primary" @click="renewHandleClick">{{ $lang.renew }}&#32;</el-button>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.billingcycle_desc }}</span>
              </el-form-item>
              <el-form-item :label="$lang.state" prop="domainstatus">
                <el-select :class="formData.domainstatus" :style='{   width: "200px" }' size="small" :placeholder="$lang.please_choose" clearable="" @change="domainStatusChange" v-model="formData.domainstatus">
                  <el-option v-for="(e, t) in domainstatusOptions" :key='"domainstatus" + t' :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
                </el-select>
                <span v-if='"Suspended" === formData.domainstatus' class="over_hidden pl-10" :class="formData.domainstatus" style="height: 36px; white-space: nowrap; text-overflow: ellipsis">&#32;{{ reInstallOsInfo.host_data.suspendreason }}&#32;</span>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.domainstatus_desc }}</span>
              </el-form-item>
              <el-form-item :label="$lang.promo_code" prop="promoid">
                <el-select :style='{   width: "210px" }' size="small" :placeholder="$lang.select_promo_code" clearable="" v-model="formData.promoid">
                  <el-option-group v-for="(t, a) in promoidOptions" :key='"promoGroup" + a' :label="t.promo_codeGroupName">
                    <el-option v-for="(e, t) in t.child" :key='"promo" + t' :label="e.promo_desc" :value="e.id"></el-option>
                  </el-option-group>
                </el-select>
                <span v-if='"zjmf_api" === product.api_type &amp;&amp; product.upstream_pid &gt; 0' class="ml-10">{{ upstream_host.promo_code }}</span>
              </el-form-item>
              <el-form-item v-if='"zjmf_api" == product.api_type || "manual" == product.api_type' label="成本">
                <span>
                  <el-input :style='{   width: "200px" }' size="small" v-model="formData.upstream_cost"></el-input>
                </span>
              </el-form-item>
            </el-row>
          </div>
        </el-col>
      </template>
      <template v-if="configArray.length">
        <el-col :span="24">
          <div class="wrapper__from mb-10" :data-title="$lang.product_configuration">
            <el-row class="max-1200 ml-23">
              <template v-for="(configItem, a) in configArray">
                <el-form-item v-if="20 != configItem.option_type" :key='"configItem" + a' :label="configItem.option_name">
                  <el-select v-if="1 === configItem.option_type || 6 === configItem.option_type || 8 === configItem.option_type || 10 === configItem.option_type || 13 === configItem.option_type" :style='{   width: "200px" }' size="small" clearable="" @change="applyInterfaceDis = false" v-model="configItem.option_value">
                    <el-option v-for="(e, t) in configItem.sub" :key='"Dropdown" + t' :label="e.show_pricing" :value="e.id"></el-option>
                  </el-select>
                  <div v-show="configItem.option_type === 2">
                    <el-radio v-for="(a, l) in configItem.sub" :key='"Radio" + l' :label="a.id" @change="applyInterfaceDis = false" v-model="configItem.option_value">&#32;{{ a.show_pricing }}&#32;</el-radio>
                  </div>
                  <el-checkbox v-for="(a, l) in configItem.sub" v-show="configItem.option_type === 3" :key='"yes/no" + l' :true-label="configItem.option_value" :false-label="void 0" @change="applyInterfaceDis = false" v-model="configItem.option_value">{{ a.show_pricing }}</el-checkbox>
                  <el-slider v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(configItem.option_type)" style="width: 90px" :min="0" :max="configItem.qty_maximum" :disabled="configItem.qty_minimum === configItem.qty_maximum" @change="function (a, s) {   changeConfigItem(a, s, configItem); }" v-model="configItem.option_value"></el-slider>
                  <el-input-number v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(configItem.option_type)" class="ml-10" :style='{   width: "100px" }' size="mini" :min="0" :max="configItem.qty_maximum" :controls="true" :precision="0" :disabled="configItem.qty_minimum === configItem.qty_maximum" @change="function (a, s) {   changeConfigItem(a, s, configItem); }" v-model="configItem.option_value"></el-input-number>
                  <el-cascader v-if="5 === configItem.option_type || 12 === configItem.option_type" :style='{   width: "200px" }' size="small" :options="configItem.sub" :props='{   expandTrigger: "hover" }' @change="applyInterfaceDis = false" v-model="configItem.option_value"></el-cascader>
                </el-form-item>
                <template v-if="20 === configItem.option_type">
                  <el-form-item :key='"configItem" + a' :label="configItem.option_name">
                    <el-select size="small" @change="getLinkAgeList(configItem)" v-model="configItem.option_value">
                      <el-option v-for="(e, t) in configItem.sub" :key='"Dropdown" + t' :label="e.option_name" :value="e.id"></el-option>
                    </el-select>
                  </el-form-item>
                  <el-form-item v-for="(configItemTwo, a) in configItem.son" :key='"configItemTwo" + a' :label="configItemTwo.option_name">
                    <el-select size="small" @change="getLinkAgeListTwo(configItemTwo)" v-model="configItemTwo.option_value">
                      <el-option v-for="(e, t) in configItemTwo.sub" :key='"DropdownTwo" + t' :label="e.option_name" :value="e.id"></el-option>
                    </el-select>
                  </el-form-item>
                </template>
              </template>
            </el-row>
            <el-row class="ml-23 mb-20">
              <el-button size="small" type="primary" :loading="submitLoading" @click="applyToInterface">&#32;{{ $lang.apply_interface }}&#32;</el-button>
            </el-row>
          </div>
        </el-col>
      </template>
      <el-col v-if="customList.length" :span="24">
        <div class="wrapper__from mb-10" :data-title="$lang.custom_field">
          <el-row class="max-1200 ml-23">
            <template v-for="(item, a) in customList">
              <el-form-item :key='"customFileds" + a' :label="item.fieldname" :required="1 === item.required">
                <el-input v-if='"text" === item.fieldtype || "link" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]"></el-input>
                <el-input v-else-if='"password" === item.fieldtype' :style='{   width: "200px" }' size="small" show-password="" v-model="customForm[item.id]"></el-input>
                <el-select v-else-if='"dropdown" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]">
                  <el-option v-for="(e, t) in getCustomOption(item.fieldoptions)" :key='"subItem" + t' :label="e" :value="e"></el-option>
                </el-select>
                <el-checkbox v-else-if='"tickbox" === item.fieldtype' true-label="true" false-label="false" v-model="customForm[item.id]"></el-checkbox>
                <el-input v-else :style='{   width: "200px" }' size="small" :placeholder="item.description" type="textarea" :autosize="{   minRows: 3,   maxRows: 6 }" v-model="customForm[item.id]"></el-input>
              </el-form-item>
            </template>
          </el-row>
        </div>
      </el-col>
    </el-row>
  </el-form>
  <div class="bottomOperation">
    <el-col style="width: max-content; marginRight: 10px">
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
      <el-button size="small" @click="cancel">{{ $lang.cancel_changes }}</el-button>
    </el-col>
    <el-col style="width: max-content">
      <el-button class="mr-10" size="small" type="danger" :loading="delLoading" @click="del">{{ $lang.delete_record }}&#32;</el-button>
    </el-col>
  </div>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="diaVisible" :title="$lang.transfer_ownership" width="500px" @update:visible="diaVisible = $event" @open="getClientList" @close="onClose">
    <el-form ref="diaForm" :model="diaformData" :rules="diarules" label-width="100px">
      <el-form-item :label="$lang.client" :rules='{   required: true,   message: $lang.select_client,   trigger: "blur" }'>
        <el-autocomplete :style='{   width: "100%" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.please_enter_user_name" @input="clearUid" @select="handleSelect" v-model="diaformData.username">
          <template slot-scope="{ item: a }">
            <el-row>
              <el-col :span="24">
                <span style="font-size: 14px">{{ a.username }}</span>
                <span>{{ a.companyname ? " (" + a.companyname + ")" : "" }}</span>
                <span>{{ a.id ? " - #" + a.id : "" }}</span>
              </el-col>
              <el-col style="margin-top: -10px" :span="24">
                <span style="font-size: 12px; color: #999">{{ a.email &amp;&amp; a.phonenumber ? a.email + " - " : a.email }}</span>
                <span style="font-size: 12px; color: #999">{{ a.phonenumber ? "" + a.phonenumber : "" }}</span>
              </el-col>
            </el-row>
          </template>
        </el-autocomplete>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="transferTop">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.rescue_system" :visible="rescueDialogFormVisible" width="500px" @update:visible="rescueDialogFormVisible = $event">
    <el-form ref="rescueFormRef" :model="rescueForm" label-width="80px">
      <el-form-item class="fixSelcet" :label="$lang.operate_system">
        <el-select style="width: 100%" size="small" :placeholder="$lang.select_operate_system" v-model="rescueForm.system">
          <el-option label="Linux" :value="1"></el-option>
          <el-option label="Windows" :value="2"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="rescueDialogFormVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="rescueSubmit">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.reset_password" :visible="isCrack" width="600px" height="600px" @update:visible="isCrack = $event" @closed="crackPassFunc">
    <el-form ref="crackPassObj" class="demo-reloadSystemData" :model="crackPassObj" :rules="crackRules" label-width="95px">
      <el-form-item label="">
        <span>{{ $lang.default_crack_password }}</span>
      </el-form-item>
      <el-form-item :label="$lang.password" prop="password">
        <el-input size="small" type="text" autocomplete="off" clearable="" v-model="crackPassObj.password"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.crack_other">
        <el-checkbox-group v-model="crackRest">
          <el-checkbox value="1" label="1">{{ $lang.select_crack_user_password }}</el-checkbox>
        </el-checkbox-group>
      </el-form-item>
      <el-form-item v-show="crackRest.length === 0 ? false : true" :label="$lang.custom_user">
        <el-input size="small" type="text" placeholder="" autocomplete="off" clearable="" v-model="crackPassObj.user"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="isCrack = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="crackSubmit">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.allocation_server" :visible="dcimAssignDialog" width="90%" @update:visible="dcimAssignDialog = $event" @opened="getDcimServerList" @closed="dcimDialogClosed">
    <el-row :gutter="10">
      <el-col :span="3" :offset="12">
        <el-input size="small" :placeholder="$lang.please_ip" clearable="" @keyup.enter.native="getDcimServerList" v-model="search.search"></el-input>
      </el-col>
      <el-col :span="3">
        <el-select :style='{   width: "100%" }' size="small" clearable="" :placeholder="$lang.search_state" v-model="search.status">
          <el-option v-for="e in statusOptions" :key="e.value" :style="{   color: e.color }" :label="e.label" :value="e.value"></el-option>
        </el-select>
      </el-col>
      <el-col :span="3">
        <el-select :style='{   width: "100%" }' size="small" clearable="" :placeholder="$lang.search_group" v-model="search.group">
          <el-option v-for="e in server_groupOptions" :key="e.id" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-col>
      <el-col :span="3">
        <el-button size="small" type="primary" icon="el-icon-search" @click="getDcimServerList">{{ $lang.search }}&#32;</el-button>
      </el-col>
    </el-row>
    <el-table class="mt-10" :data="dcimTableData" max-height="500">
      <el-table-column prop="id" :label="$lang.ID_tag">
        <template slot-scope="{ row: a }">
          <a class="dcim_a" :href="a.dcim_url" target="blank">{{ a.id }}-{{ a.wltag }}</a>
        </template>
      </el-table-column>
      <el-table-column prop="typename" :label="$lang.model"></el-table-column>
      <el-table-column prop="ip_num" :label="$lang.IP_number">
        <template slot-scope="{ row: row }">
          <span v-show="!row.ip.length"></span>
          <el-popover v-show="row.ip.length" trigger="hover" placement="right" height="600" popper-class="mypopper">
            <table style="border-spacing: 0">
              <thead>
                <tr>
                  <th class="popover_table_th1">IP</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(t, a) in row.ip" :key="a" class="popover_table_tr">
                  <td class="popover_table_th1">{{ t.ipaddress }}</td>
                </tr>
              </tbody>
            </table>
            <div class="name-wrapper" slot="reference">
              <span>{{ row.mainip }}</span>
              <span style="color: #409EFF">{{ 1 !== row.ip_num ? "(" + row.ip_num + ")" : "" }}</span>
            </div>
          </el-popover>
        </template>
      </el-table-column>
      <el-table-column prop="in_bw" :label="$lang.bandwidth">
        <template slot-scope="{ row: a }">
          <span>{{ parseInt(a.in_bw) || "0" }} / {{ a.out_bw || "0Mbps" }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="remarks" :label="$lang.remark"></el-table-column>
      <el-table-column prop="status" :label="$lang.state">
        <template slot-scope="{ row: a }">
          <span :style="{   color: statusColor[a.status] }">{{ _f("dcimStatusFilter")(a.status) }}</span>
          <a v-if="a.self" class="dcim_a" href="#" @click="toInnerPage(a.uid, a.hostid)">{{ a.email ? "(" + a.email + ")" : "" }}</a>
        </template>
      </el-table-column>
      <el-table-column prop="group_name" :label="$lang.group"></el-table-column>
      <el-table-column :label="$lang.operation" width="80">
        <template slot-scope="{ row: a }">
          <el-button size="small" type="text" :disabled='!["1", "5"].includes(a.status)' @click="assignHandleClick(a.id)">{{ $lang.distribution }}&#32;</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  </el-dialog>
  <el-dialog :title="$lang.pause" :visible="pauseDialogVisible" width="500px" @update:visible="pauseDialogVisible = $event" @open="pausePage">
    <el-form ref="pauseFormRef" :model="pauseForm" label-width="120px">
      <el-form-item :label="$lang.pause_reason_type">
        <el-select style="width: 100%" size="small" :placeholder="$lang.select_pause_reason_type" @change='"other" == pauseForm.reason_type &amp;&amp; (pauseForm.reason = "")' v-model="pauseForm.reason_type">
          <el-option :label="$lang.excess_dosage" value="flow"></el-option>
          <el-option :label="$lang.due" value="due"></el-option>
          <el-option :disabled="1 == uncertifi" :label="$lang.no_certify" value="uncertifi"></el-option>
          <el-option :label="$lang.other" value="other"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if='"other" == pauseForm.reason_type' :label="$lang.pause_reason" :rules='{   required: true,   message: $lang.enter_pause_reason,   trigger: "blur" }'>
        <el-input size="small" maxlength="20" :placeholder="$lang.enter_pause_reason" show-word-limit="" v-model="pauseForm.reason"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="pauseDialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="suspendLoading" @click="pauseSubmit">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog class="reloadSystem" :title="$lang.reinstall_the_system" :visible="isReloadSystem" width="700px" @update:visible="isReloadSystem = $event" @colsed="onClosed" @open="reloadSystemPopup">
    <el-form ref="reloadSystemDataRef" class="demo-reloadSystemData" :model="reloadSystemData" :rules="reinstallRules" label-width="80px">
      <el-row :gutter="10">
        <el-col :span="10">
          <el-form-item class="reload-deta theme_color" label-width="80px" :label='$lang.host_name + ":"'>&#32;{{ reInstallOsInfo.host_data ? reInstallOsInfo.host_data.domain : "" }}</el-form-item>
        </el-col>
        <el-col :span="7">
          <el-form-item class="reload-deta theme_color" label-width="60px" :label='$lang.lord_ip + ":"'>&#32;{{ reInstallOsInfo.host_data ? reInstallOsInfo.host_data.dedicatedip : "" }}</el-form-item>
        </el-col>
        <el-col :span="7">
          <el-form-item class="reload-deta theme_color" label-width="60px" :label='$lang.remark + ":"'>&#32;{{ reInstallOsInfo.host_data ? reInstallOsInfo.host_data.remark : "" }}</el-form-item>
        </el-col>
      </el-row>
      <el-form-item :label="$lang.operate_system" prop="systemVal">
        <el-select class="systemVal" :style='{   width: "190px" }' size="small" :placeholder="$lang.please_choose" @change="systemChang" v-model="reloadSystemData.systemVal">
          <template slot="prefix">
            <img style="height: 20px; margin-right: 10px; margin-top: 10px" :src='"/upload/common/system/" + osSelectedSvg + ".svg"' alt="">
          </template>
          <el-option v-for="t in systemArray" :key="t.value" :label="t.label" :value="t.value"><img style="height: 15px; marginRight: 10px" :src='"/upload/common/system/" + getOsSvg(t.value) + ".svg"' alt="">{{ t.label }}&#32;</el-option>
        </el-select>
        <el-select class="versionsVal" :style='{   marginLeft: "10px",   width: "calc(100% - 200px)" }' size="small" :placeholder="$lang.please_choose" @change="versionsChang" v-model="reloadSystemData.versionsVal">
          <el-option v-for="t in versionsArray" :key="t.id" :label="t.label" :value="t.value">&#32;{{ t.label }}&#32;</el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.password" prop="rootPass">
        <el-input size="small" type="password" show-password="" autocomplete="off" clearable="" v-model="reloadSystemData.rootPass"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.port" prop="port">
        <el-input size="small" :placeholder="$lang.port" v-model="reloadSystemData.port">
          <template slot="append">
            <el-button style="background: #409eff; color: #ffffff; border-radius: 0 4px 4px 0" size="small" type="primary" @click="portRandom">{{ $lang.random_port }}&#32;</el-button>
          </template>
        </el-input>
      </el-form-item>
      <el-form-item v-show="showSubType" :label="$lang.partition_type" prop="subareaType">
        <el-row>
          <el-col :span="16">
            <el-radio-group @change="subTypeFunc" v-model="reloadSystemData.subareaType">
              <el-radio label="0">{{ $lang.full_format }}</el-radio>
              <el-radio label="1">{{ $lang.first_partition_format }}</el-radio>
            </el-radio-group>
          </el-col>
          <el-col :span="8">
            <el-checkbox-group class="advanced" @change="advancedFunc" v-model="advanced">
              <el-checkbox value="1" :label="$lang.senior">{{ $lang.senior }}</el-checkbox>
            </el-checkbox-group>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-show="showDisk" :label="$lang.disk">
        <el-select class="disk-w" size="small" :placeholder="$lang.please_choose" v-model="reloadSystemData.disk">
          <el-option v-for="t in diskArray" :key="t.id" :label="t.name" :value="t.id">&#32;{{ t.name }}&#32;</el-option>
        </el-select>
      </el-form-item>
      <p v-if='"1" === reloadSystemData.subareaType' class="hintStr">&#32;{{ hintStr }}&#32;</p>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="isReloadSystem = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="saveReloadSystem">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.reinstall_the_system" :visible="reinstallDialog" width="600px" @update:visible="reinstallDialog = $event" @close="osReinstallFrom.osSelected = []">
    <el-form ref="osReinstall" :model="osReinstallFrom" :rules="osReinstallRules" label-width="80px">
      <el-form-item :label="$lang.operate_system" prop="osSelected" :rules="{   required: true,   message: $lang.system_not_empty }">
        <el-cascader :style='{   width: "100%" }' :options="osArr" :props='{   expandTrigger: "hover" }' @change="osChange" v-model="osReinstallFrom.osSelected"></el-cascader>
      </el-form-item>
      <el-form-item v-if="pageData.reinstall_random_port" class="creakInput" style="width: 60%" :label="$lang.port" prop="port">
        <el-input-number :controls="false" :precision="0" v-model="osReinstallFrom.port"></el-input-number>
        <img class="creakInputRandom" style="width: 18px; cursor: pointer; margin-left: 10px" src="img/random.7d25fffa.svg" alt="" @click="randomPort">
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="reinstallDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="saveReinstall">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.reset_password" :visible="crackDialog" width="600px" @update:visible="crackDialog = $event" @open="creatCode(12)" @close='crackFrom.password = ""'>
    <el-form ref="crackPassword" :model="crackFrom" :rules="crackFromRules" label-width="80px">
      <el-form-item :label="$lang.password" prop="password">
        <el-input show-password="" v-model="crackFrom.password"></el-input>
        <img class="creakInputRandom" src="img/random.7d25fffa.svg" alt="" @click="creatCode(12)">
      </el-form-item>
      <div v-if="errorMsg" class="el-form-item__content">
        <div class="el-form-item__error" style="left: 80px">{{ errorMsg }}</div>
      </div>
    </el-form>
    <div v-if='"on" === powerStatus &amp;&amp; ("dcimcloud" === productType || "dcim" === productType &amp;&amp; "bms" === product.config_option1)' class="force_off_tips mb-20">
      <div class="mb-20">{{ $lang.operation_require_shutdown }}：</div>
      <div class="mb-10"><span class="red-point"></span>&#32;{{ $lang.will_shutdown_interrupt }}&#32;</div>
      <div><span class="red-point"></span>&#32;{{ $lang.force_shutdown_loss }}&#32;</div>
    </div>
    <div v-if='"on" === powerStatus &amp;&amp; ("dcimcloud" === productType || "dcim" === productType &amp;&amp; "bms" === product.config_option1)' class="force_off_item">
      <label class="tar"><span style="color: #f66e6e; margin-right: 5px">*</span>{{ $lang.force_shutdown }}</label>
      <el-checkbox v-model="agreeOff">{{ $lang.agree_forced_shutdown }}</el-checkbox>
    </div>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="crackDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" :disabled='!agreeOff &amp;&amp; "on" === powerStatus &amp;&amp; ("dcimcloud" === productType || "dcim" === productType &amp;&amp; "bms" === product.config_option1)' @click="saveCrack">&#32;{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.pause" :visible="suspendDialog" width="600px" @update:visible="suspendDialog = $event" @close='suspendFrom.reason = ""'>
    <el-form ref="suspendRef" :model="suspendFrom" label-width="120px">
      <el-form-item :label="$lang.pause_reason_type">
        <el-select style="width: 100%" size="small" :placeholder="$lang.select_pause_reason_type" @change='"other" == suspendFrom.reason_type &amp;&amp; (suspendFrom.reason = "")' v-model="suspendFrom.reason_type">
          <el-option :label="$lang.excess_dosage" value="flow"></el-option>
          <el-option :label="$lang.due" value="due"></el-option>
          <el-option :disabled="1 == uncertifi" :label="$lang.no_certify" value="uncertifi"></el-option>
          <el-option :label="$lang.other" value="other"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if='"other" == suspendFrom.reason_type' :label="$lang.pause_reason" prop="reason" :rules='{   required: true,   message: $lang.enter_pause_reason,   trigger: "blur" }'>
        <el-input size="small" maxlength="20" :placeholder="$lang.enter_pause_reason" show-word-limit="" v-model="suspendFrom.reason"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="suspendDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="saveSuspend">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <el-dialog :visible="sendMsgVisible" :title="$lang.send_message" width="500px" :show-close="true" @update:visible="sendMsgVisible = $event" @open="sendDialogOpen">
    <el-form ref="sendMsgForm" :model="sendMsgformData" :rules="sendMsgrules" label-width="auto">
      <el-form-item :label="$lang.send_text_message" prop="msgid">
        <el-select style="width: 90%" size="small" :placeholder="$lang.please_choose" filterable="" clearable="" :disabled="!sendMsgformData.msgtype" @change="msgSelectChange" v-model="sendMsgformData.msgid">
          <el-option v-for="(e, t) in msgOptions" :key="t" :label="e.title" :value="e.id"></el-option>
        </el-select>
        <el-checkbox class="ml-10" :true-label="1" :false-label="0" @change="msgCheckChange" v-model="sendMsgformData.msgtype"></el-checkbox>
      </el-form-item>
      <el-form-item :label="$lang.sendmail" prop="emaid">
        <el-select style="width: 90%" size="small" :placeholder="$lang.please_choose" filterable="" clearable="" :disabled="!sendMsgformData.ematype" @change="emailSelectChange" v-model="sendMsgformData.emaid">
          <el-option v-for="(e, t) in emailOptions" :key="t" :label="e.name" :value="e.id"></el-option>
        </el-select>
        <el-checkbox class="ml-10" :true-label="1" :false-label="0" @change="emailCheckChange" v-model="sendMsgformData.ematype"></el-checkbox>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button size="small" @click="sendMsgVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="sendMsgHandleClick">&#32;{{ $lang.delivery_confirm }}</el-button>
    </div>
  </el-dialog>
  <distributionDia ref="distributionDia" :visible="distributionVis" :title="$lang.distribution" @update:visible="distributionVis = $event" @distribution-success="distributionSuccess"></distributionDia>
  <Reinstall ref="reinstallDia" :visible="reinstallVis" :title="$lang.reinstall_the_system" @update:visible="reinstallVis = $event" @reinstall-success="reinstallDcimSuc"></Reinstall>
  <Crackpass ref="crackpassDia" :visible="crackPassVis" :title="$lang.cracking_password" @update:visible="crackPassVis = $event" @crackpass-success="crackpassDcimSuc"></Crackpass>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="renewDialogVis" :title="$lang.create_bill_use_balance" width="450px" @update:visible="renewDialogVis = $event">
    <el-radio-group :style='{   width: "100%" }' v-model="renewUseCredit">
      <div v-if="parseFloat(pageData.credit) &gt; 0" class="mt-10">
        <el-radio :label="1">{{ $lang.remain_sum }}{{ pageData.credit }}，{{ $lang.apply_to_bill }}</el-radio>
      </div>
      <div class="mt-10">
        <el-radio :label="2">{{ $lang.marked_paid_account }}</el-radio>
      </div>
      <div class="mt-10">
        <el-radio :label="3">{{ $lang.not_account_bill }}</el-radio>
      </div>
    </el-radio-group>
    <div slot="footer">
      <el-button size="small" @click="renewDialogVis = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="renewSubmit">{{ $lang.confirm }}&#32;</el-button>
    </div>
  </el-dialog>
  <div class="refundbox">
    <el-dialog v-on="$listeners" v-bind="$attrs" :visible="refundVis" :title="$lang.refund" width="500px" @update:visible="refundVis = $event">
      <el-form ref="refundForm" :model="refundFormData" label-width="100px">
        <el-form-item :label="$lang.manage_bill">
          <el-table :data="refundTableData">
            <el-table-column prop="invoice_id" :label="$lang.bill_number"></el-table-column>
            <el-table-column prop="amount" :label="$lang.sum"></el-table-column>
            <el-table-column prop="type_zh" :label="$lang.type"></el-table-column>
          </el-table>
        </el-form-item>
        <el-form-item :label="$lang.choose_refund_plan">
          <el-radio-group>
            <el-radio :label="1">{{ $lang.by_the_day }}</el-radio>
            <el-radio :label="2">{{ $lang.full_refund }}</el-radio>
            <el-radio :label="3">{{ $lang.custom }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item :label="$lang.refundable_amount">
          <span class="mr-10">￥888.00元</span>
          <el-select size="mini">
            <el-option :label="$lang.refund_to_balance"></el-option>
            <el-option :label="$lang.marked_refund_only"></el-option>
          </el-select>
        </el-form-item>
      </el-form>
      <div slot="footer">
        <el-button size="small" @click="refundVis = false">{{ $lang.cancel }}</el-button>
        <el-button size="small" type="primary" :loading="submitLoading">{{ $lang.confirm }}</el-button>
      </div>
    </el-dialog>
    <el-dialog title="推送消息" :visible="pushMsgDialogVisible" width="30%" @update:visible="pushMsgDialogVisible = $event">
      <el-form label-position="right" label-width="100px">
        <div style="font-size: 12px; margin-bottom: 16px">请确认以下产品信息:</div>
        <el-form-item label="IP:">
          <span>{{ formData.dedicatedip }}</span>
        </el-form-item>
        <el-form-item label="所有IP:">
          <span>{{ formData.assignedips }}</span>
        </el-form-item>
        <el-form-item label="用户名:">
          <span>{{ formData.username }}</span>
        </el-form-item>
        <el-form-item label="密码:">
          <span>{{ formData.password }}</span>
        </el-form-item>
        <el-form-item v-if="domainstatusOptions[formData.domainstatus]" label="产品状态:">
          <span :style="{   color: domainstatusOptions[formData.domainstatus].color }">{{ domainstatusOptions[formData.domainstatus].name }}</span>
        </el-form-item>
      </el-form>
      <span class="dialog-footer" slot="footer">
        <el-button type="primary" @click="pushMsg">确认推送</el-button>
        <el-button @click="pushMsgDialogVisible = false">取消</el-button>
      </span>
    </el-dialog>
    <el-dialog :title="$lang.rescue_system" :visible="rescueCloudVisible" width="500px" @update:visible="rescueCloudVisible = $event">
      <el-form ref="rescueCloudRef" :model="rescueCloudForm" label-width="80px" :rules="cloudRescue">
        <el-form-item class="fixSelcet" :label="$lang.operate_system">
          <el-select style="width: 100%" size="small" :placeholder="$lang.select_operate_system" v-model="rescueCloudForm.system">
            <el-option label="Windows" :value="1"></el-option>
            <el-option label="Linux" :value="2"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.password" prop="temp_pass">
          <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_password" show-password="" auto-complete="new-password" v-model="rescueCloudForm.temp_pass">
            <el-button slot="append" @click="creatCode(12)">{{ $lang.random_cipher }}</el-button>
          </el-input>
        </el-form-item>
        <div v-if='"on" === powerStatus &amp;&amp; "dcimcloud" === productType' class="force_off_tips mb-20">&#32;{{ $lang.moreInterface9 }}&#32;</div>
        <el-form-item v-if='"on" === powerStatus &amp;&amp; "dcimcloud" === productType' :label="$lang.force_shutdown" prop="agree">
          <el-checkbox v-model="rescueCloudForm.agree">{{ $lang.agree_forced_shutdown }}</el-checkbox>
        </el-form-item>
      </el-form>
      <div class="dialog-footer" slot="footer">
        <el-button size="small" @click="rescueCloudVisible = false">{{ $lang.cancel }}</el-button>
        <el-button size="small" type="primary" :loading="submitLoading" @click="rescueCloudSubmit">{{ $lang.confirm }}&#32;</el-button>
      </div>
    </el-dialog>
  </div>
</div>
</template>

<script>
// Baseline module 538f in js/CustomerProductInnerpage~852bc656.b171e124.js:1:11405
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.d(exports, "a", function () {
    return s;
  }), requireModule.d(exports, "b", function () {
    return l;
  });
  var s = __adminRender0,
    l = __adminStaticRenderFns0;
}
</script>

<style scoped data-scope="data-v-fb095eb0">
.creakInputRandom {
  position: absolute;
  top: 50%;
  right: 30px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  width: 18px;
  cursor: pointer;
}
.inner {
  padding-top: 8px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  height: calc(100vh - 220px) !important;
  padding-bottom: 50px;
}
.wrapper__from.h40 {
  padding-top: 40px;
}
.wrapper__from.h40:after {
  height: 40px;
}
.product_btnGroup {
  position: absolute;
  right: 10px;
  top: 7px;
  z-index: 11;
}
.product_btnGroup button {
  height: 26px;
  padding: 0 17px;
  border: 1px solid #2f54ea;
  color: #2f54ea;
}
.popover_table_th1 {
  width: 200px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.dcim_a {
  color: #409eff !important;
}
.pro {
  display: inline-block;
}
.mypopper {
  height: 400px;
}
.reinstall {
  height: 60px;
  color: #3699ff;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: start;
  -ms-flex-pack: start;
  justify-content: flex-start;
}
.Active,.Active::v-deep .el-input__inner {
  color: #3fbf70 !important;
}
.Cancelled,.Cancelled::v-deep .el-input__inner {
  color: #959799 !important;
}
.Deleted,.Deleted::v-deep .el-input__inner {
  color: #2d2d2d !important;
}
.Fraud,.Fraud::v-deep .el-input__inner {
  color: red !important;
}
.Pending,.Pending::v-deep .el-input__inner {
  color: #fca426 !important;
}
.Suspended,.Suspended::v-deep .el-input__inner {
  color: #e31519 !important;
}
.inner::v-deep .el-form-item__content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.configbox::v-deep .el-form-item__label {
  color: #aaa;
}
@media screen and (max-width:768px) {
  .inner .finance::v-deep .el-form-item__content {
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
  }
  .reinstall {
    -webkit-box-pack: end !important;
    -ms-flex-pack: end !important;
    justify-content: flex-end !important;
  }
  .from_adaptation .wrapper__from.h40 {
    padding-top: 70px !important;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup {
    top: 25px;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup .el-button {
    padding: 0 10px !important;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup .el-button+.el-button {
    margin-left: 5px !important;
  }
  .from_adaptation .wrapper__from.h40:after {
    height: 60px;
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
    padding-top: 5px;
  }
}
.force_off_tips {
  border: 1px solid #fde3e3;
  border-radius: 4px;
  background: #fff1f1;
  color: #f66e6e;
  padding: 20px;
  margin-top: 15px;
}
.force_off_item label {
  display: inline-block;
  width: 80px;
  padding-right: 12px;
}
.refundbox::v-deep .el-form-item__content {
  min-height: 40px;
}
::v-deep .el-alert__content {
  padding-right: 30px;
}
</style>
