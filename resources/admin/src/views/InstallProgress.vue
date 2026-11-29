<template>
<div class="mw-m mt-40 mb-20">
  <el-button @click="qwe">qwe</el-button>
  <el-card class="progress_card" shadow="always">
    <div>
      <div class="progress-title">
        <div style="font-size: 20px">应用安装进度</div>
        <div style="font-size: 16px">【Cpanel经销商主机对接模块】</div>
      </div>
      <div class="progress-num">
        <div class="flexc-v" style="font-size: 20px; color: #666666">
          <img v-if="percentage &gt;= 100 &amp;&amp; !fail" class="mr-10" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAYAAABzenr0AAADtElEQVRYR61XX2hbVRz+fvdeayfTZbIHhQkTJxYZsjUZrMyOXRSkSJkgooU9+LCBDyLtWnQPG8uYQguaRF/24IMvhRXci1DfKhlpRx9MtiJlU1DoQGjBVpta2mDOuZ+cmybGpMm9SXMf7/md3/f9/pzvd44g5Pdy+tr+buvgmyLeWRHEQByGyDP+dnKFgiUQC6R1p+D99f0D9/pmGNcSZBS9+9UL0PqygOch0h1kX+IDAz4F2x7Pnf7ot2Z7GhIwET9hR24A/BAiThjgOhtSUTC+pjY+W3Ljhd187EogNpd6ieRtAY61BVy/aUFb+q37p8ce1S7VEeid/TJqUU9X6tshBqZPYFlns68O/1Lt8n8ETOTwvDsdBy8jkitKS9+CO7JU/lUhYGq+z4nMdzDtjXKXzap8H9y4MgYVArFMMgnBcKcy3swPwU9z/ZeuVgj0phNHLRsP2+72VlmThX908cWf3E9+9zMQzSS/EcH7rfoJsif4cylK6ak/okhlz4yMSOm8H/gjrMgEgVb6DZzeVvmh7sci5yxisnYfifU1nX9WeudS71rkVFjHYewIGc+p9asnuiLnbO1NNSqtB29QonPJr4W4EMZxsA0LHnnx3pnRyRN3U283A/d9ESmJzSZ/BBALdh5gQa5ojcH77qVsKPCSuxmJZRLLHRCe7JYqDj5wP15pARxmgpoMsElsCxAugnK+oY1wcrW4cdEMm1bA/QqQq00JaMWTfkozifcskZsCRP4jQkVYV3L9wxPmX6vgpRbwCSSWgZ2LRU2YJG7ndH7IyObxdPKI7fCWQE4R2CS8oXv9o9PtgvsEdkrQtAmrSSAdd6JOZBRKfZdzx3yRaSfyqjhnJJpJ3RThB816nMDctlofqL1m7RG8dAxNfW2RW0HHsJbEnsEBeOCAL8X7nMiyAPvDkni86+AbgSITKBtcXdMbz5WGUQtqSGBRyJ49T07uDCNDwB/HDh4CbV4+g1JXt87CllLPG+GqXEiis4kbArnSsq82NhByuawfFQJH0vHuQ86BeQDH2/AZeotp5pzKu3VXMuPBiI1jc74Ds2FXQiSWtnWxz6S+bFB3LY+mP+8R20p3moQBh9YDZQFrSKCSCQffdmRM+5pvhKz4TnXkTQn4i77sPnVNgDEg3JuwPu8sEFY8p9a/KNe81ibwcfpKeuJwl901SsGFMGJVGbOQyS1dnNgt6moSgQTKxuaUPO08+bpF6zUIjlFwFGRJPUU2hfgVxKIn3g9/qr9nGj1GazPwL1Ydw+iBLUjQAAAAAElFTkSuQmCC" alt="">
          <img v-if="fail" class="mr-10" src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAYAAABzenr0AAADqElEQVRYR72XTWhcVRTHf2cyycy0Y/KmatJkQhBai0KrbnRTYSoWQbAGMWDRjdWFC9GIWnARPyKG0tbiJ7ixdiUtSFVQEC0VlEgN9WshVaia0mbGNNpmJpk0k8zkHXmvmTB9874yjH27xzvvf3733nP+914h5JODNWDcY0IGuFVgg0KXIEug/wB/gPwMfNvD9DGBUhhpCQqawLhN0N0Q6QfWBsVb3wVmQT8WKvu6KZ7y+8cT4BwkBOM1gUGQljCJ62O0oui+PIXhzbDopuEKMElqSwX9UJAtjSV2/qU/CUuP9DD7u/NLHcDfJDNLRD8VxGhO8qqKTi1h3tfHzMla3SsAxjFuaIMxkM7mJr+sppAzWbi9j0u5qv4KwCSsrWCcaN60ew3B/P4ShW03wsJywV4OnMB4U5DB/2PkdRWBOdJLYWgFYIr2jYtETgnSejUAsD2itCnN/Dl7CbIYh0Ae9UoeWd9J8rknKX3+FYvffOfLGLs7Q2x7huKBdzH/vegTq++kyT8tv0IyReo8ttO5P+37h0k+/xRaqTC983FKRz9zDYw/uIPUkYNINMrM0AjFkQOeAIrm0+S75SztO1toOew3rLZtW7n22Ce2sBdEbXKzOMeFu3ZQ/uGXgBXVfsliHAR5LGjt4wP3kzr8vitEXfJ7ByiPjgVJougbksMYU+SOwGjADcL6rzrt9shDJl92hq+tGZgCuT4MgBXjhLBbKRpl9cltaxqXLKl5SzcsgBPCem8suQ1wsTGAmmq3ZQK6w3twml/9EtQkt0Yu8Zhvd/jPrI6vrggdya2Ca1nf5dkdwcuqdhGGa0OX5NVW82tRPwi7DbN0PASRI36BlrWu++Ij32p3QlzY/kCgbYP2y2loT5CaFEh4WvGel0i+8ExgtddCzL6yl9nhvb5WXLaseHkz+gBkl+dmdN061jyxi4Uvjwfaq2XbscydFN96D83P+G1Gb6fJD9oA5+nYUEZ+u1rbscK8MH9TmtLZlRNRDuNVRV4MrtxmRJi70xRet120KqfQmsUYlZD7QuMYOtpDPiNgXgFgvUyQ6BXiJ4DexhP4+B76VxvlrZ3MTVaj6o7lZ0je3EbrcYXuZkIoZE3MTB+FP2t1XS8mE1yzCaJHBTY3B0J/jMBAN/kzTj3Pq5lCPEvHkBB5Fh+PCAAsKuxJM71foOwWG+JymuiNEHtZkYf9zo0O8SLooSjlkS7mrPOm5xMIUP2z9noucAuw0XE9Pw1iHQJXdT3/D8X1nHjRg4grAAAAAElFTkSuQmCC" alt="">
          <span v-if="percentage &lt;= 99.9 &amp;&amp; !fail">正在安装</span>
          <span v-if="percentage &gt;= 100 &amp;&amp; !fail">安装成功</span>
          <span v-if="fail">安装失败</span>
          <span v-if="!fail" :style='percentage &gt;= 100 ? "color:#34C38F" : "color:#1890FF"'>{{ percentage }}%</span>
        </div>
      </div>
      <div style="padding: 30px 70px">
        <el-progress class="layui-progress-bar" :show-text="false" :stroke-width="14" :percentage="percentage" :color="customColors"></el-progress>
        <div style="height: 65px">
          <div class="flexc" style="margin: 30px 0px 20px">
            <span v-if="fail" style="font-size: 12px; color: #7E8299"><i class="el-icon-warning-outline"></i>安装器无法安装此软件，这可能是安装包有错误，错误代码 0025621</span>
          </div>
          <div class="flexc">
            <el-button v-if="percentage &gt;= 100 &amp;&amp; !fail" class="return_btn" size="small">点击返回</el-button>
            <el-button v-if="fail" class="again_btn" size="small">重新安装</el-button>
          </div>
        </div>
      </div>
      <div style="margin-top: 50px">
        <div class="process-img">
          <img v-show="percentage &gt;= 0 &amp;&amp; percentage &lt; 50 &amp;&amp; !fail" src="img/installed.6a5c4ac8.png" alt="">
          <img v-show="percentage &gt;= 50 &amp;&amp; percentage &lt; 100  &amp;&amp; !fail" src="img/Installation_in_progress.c2f14885.png" alt="">
          <img v-show="percentage &gt;= 100 &amp;&amp; !fail" src="img/Installation_in_progress.c2f14885.png" alt="">
          <img v-show="fail" src="img/Installation_failed.5f314461.png" alt="">
        </div>
      </div>
    </div>
  </el-card>
</div>
</template>

<script>
// Baseline module 6730 in js/installProgress~f71cff67.668f9aee.js:1:3183
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var s = __adminRender0,
    i = __adminStaticRenderFns0,
    n = {
      data: function () {
        return {
          percentage: 0,
          customColors: [{
            color: "#3699ff",
            percentage: 20
          }, {
            color: "#3699ff",
            percentage: 40
          }, {
            color: "#3699ff",
            percentage: 60
          }, {
            color: "#3699ff",
            percentage: 80
          }, {
            color: "#34c38f",
            percentage: 100
          }],
          fail: !1
        };
      },
      methods: {
        qwe: function () {
          this.percentage += 10, this.percentage > 100 && (this.percentage = 100);
        },
        asd: function () {
          this.fail = !0, this.customColors = [{
            color: "#e81a29",
            percentage: 20
          }, {
            color: "#e81a29",
            percentage: 40
          }, {
            color: "#e81a29",
            percentage: 60
          }, {
            color: "#e81a29",
            percentage: 80
          }, {
            color: "#e81a29",
            percentage: 100
          }];
        }
      }
    },
    r = n,
    c = (a("3855"), a("2877")),
    l = Object(c["a"])(r, s, i, !1, null, "b63b5f32", null);
  t["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-b63b5f32">
.mw-m {
  width: 1206px;
  margin: 0 auto;
}
.progress_card {
  border-radius: 12px;
}
.progress_card::v-deep .el-card__body {
  padding: 0 !important;
}
.again_btn,.return_btn {
  background: #1890ff;
  color: #fff;
  border: none;
}
.progress-title {
  height: 47px;
  padding: 0 26px;
  background: #1890ff;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.progress-title div {
  color: #fff;
}
.progress-num {
  height: 100px;
  border-bottom: 1px solid #f2f2f2;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: end;
  -ms-flex-align: end;
  align-items: flex-end;
  padding-bottom: 10px;
  position: relative;
}
.progress-num:before {
  content: "";
  position: absolute;
  top: 0;
  left: 0;
  width: 180px;
  height: 0;
  border-left: 0;
  border-top: 5px solid #1580e3;
  border-bottom: 10px solid transparent;
  border-right: 10px solid transparent;
}
.process-img img {
  width: 100%;
  height: 100%;
}
@media screen and (max-width:768px) {
  .progress-title {
    display: block;
  }
  .mw-m {
    width: 100%;
  }
}
::v-deep .layui-progress-bar .el-progress-bar__inner:before {
  content: "";
  width: 100%;
  height: 100%;
  display: block;
  background-image: repeating-linear-gradient(-45deg,hsla(0,0%,100%,.3),hsla(0,0%,100%,.3) 12.5%,transparent 0,transparent 25%);
  background-size: 80px 80px;
  -webkit-animation: move 2.5s linear infinite;
  animation: move 2.5s linear infinite;
}
@-webkit-keyframes move {
  0% {
    background-position: 80px 0;
  }
  to {
    background-position: 0;
  }
}
@keyframes move {
  0% {
    background-position: 80px 0;
  }
  to {
    background-position: 0;
  }
}
</style>
