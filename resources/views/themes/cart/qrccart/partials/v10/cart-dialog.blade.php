  <el-dialog title="" :visible.sync="cartDialog" custom-class="cartDialog" :show-close="false">
    <span class="tit">@{{lang.product_tip}}</span>
    <span slot="footer" class="dialog-footer">
      <el-button type="primary" @click="cartDialog = false">@{{lang.product_continue}}</el-button>
      <el-button @click="goToCart">@{{lang.product_settlement}}</el-button>
    </span>
  </el-dialog>
