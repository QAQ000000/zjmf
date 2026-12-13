// Baseline module 114e in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:189
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0;
  n("a9e3");
  var o = n("f6b0"),
    i = n("78e3"),
    c = n("7ded"),
    l = {
      data: function () {
        return {
          id: this.$route.query.id,
          summary: {},
          invoices: {},
          intotal: "",
          outtotal: "",
          income: "",
          credit: "",
          host_server: {},
          other_info: {},
          hosts: [],
          certificationInfo: {},
          hasCertificationInfo: !1,
          dialogVisible: !1,
          rechargeAmount: 0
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
      methods: {
        getData: async function () {
          const {data} = await Object(o["t"])(this.id);
          if (data.status === 404) {
            this.$message.error(data.msg);
            this.$router.push("/customer-list");
          }
          if (data.status !== 200) return false;
          this.summary = data.summary;
          for (const key in data.invoices) {
            if (key !== "draft" && key !== "overdue" && key !== "collections") {
              this.invoices[key] = data.invoices[key];
            }
          }
          this.intotal = data.intotal;
          this.outtotal = data.outtotal;
          this.income = data.income;
          this.credit = data.credit;
          this.host_server = data.host_server;
          this.other_info = data.other_info;
          this.hosts = data.hosts ? data.hosts.reverse() : data.hosts;
          this.$store.dispatch("addcustomerInfo", data.summary);
        },
        toShopping: async function () {
          const {data} = await Object(o["w"])(this.id);
          if (data.status !== 200) this.$message.error(data.msg);
          else localStorage.setItem("OrfLcI2IqQItv0vS", data.jwt);
        },
        setToken: function () {},
        getCommon: async function () {
          const {data} = await Object(c["b"])();
          if (data.status !== 200) this.$message.error(data.msg);
          else localStorage.setItem("common", JSON.stringify(data.data));
        },
        personDetail: async function () {
          const {data} = await Object(o["z"])(this.$route.query.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.hasCertificationInfo = false;
            return;
          }
          this.certificationInfo = data.certifi_message;
          this.hasCertificationInfo = true;
        },
        addBillHandleClick: async function () {
          const {data} = await Object(o["c"])({uid: this.id});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          setTimeout(() => {
            this.$router.push({
              path: "/bill-detail",
              query: {id: data.invoice_id, uid: this.id}
            });
          }, 500);
        },
        creatBillHandleClick: async function () {
          const {data} = await Object(o["b"])({uid: Number(this.id), amount: this.rechargeAmount});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.dialogVisible = false;
          this.$router.push({path: "/customer-view/bill", query: {id: this.id}});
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
        closeCustomer: function () {
          this.$confirm(this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(o["h"])(this.id);
            if (data.status !== 200) return false;
            this.$message({type: "success", message: this.$lang.close_success});
          }).catch(() => {
            this.$message({type: "info", message: "".concat(this.$lang.cancel_operation)});
          });
        },
        deleteCustomer: function () {
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(o["m"])(this.id);
            if (data.status !== 200) return false;
            this.$message({type: "success", message: this.$lang.delete_success});
            this.$router.push({name: "customerList"});
          }).catch(() => {
            this.$message({type: "info", message: this.$lang.cancel_operation});
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass;
          this.$confirm(e, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData(), this.personDetail();
      }
    },
    u = l,
    _ = (n("06e7"), n("2877")),
    d = Object(_["a"])(u, a, r, !1, null, "2cf09ed4", null);
  e["default"] = d.exports;
}
