        changeSwitchStatus: function (t) {
          this.statusSwitch = t, this.editUserData();
        },
        CompanySureEnter: function () {
          this.isShowCompanySureSelect = !0;
        },
        editUserData: async function (field) {
          const inputs = {
            company_name: "companyName",
            company_organ_code: "businessLicense",
            name: "submitPeopleName",
            idcard: "cardNumber",
            companyname: "companyCopyName",
            qq: "QQ",
            phone: "phone",
            email: "email",
            groupid: "group",
            sale_id: "sale",
            createTime: "createTime",
            register_time: "gitterTime"
          };
          if (typeof field === "string" && Object.prototype.hasOwnProperty.call(inputs, field)) {
            this.personInfoInput[inputs[field]].input = false;
          }
          const {data} = await Object(l["n"])({
            qq: this.summary.qq,
            companyname: this.summary.companyname,
            status: this.statusSwitch === true ? 1 : 0,
            username: this.certificationInfo.name,
            client_id: Number(this.id),
            phonenumber: this.summary.phonenumber,
            email: this.summary.email,
            groupid: this.customerForm.groupid,
            sale_id: this.customerForm.sale_id
          });
          if (data.status === 404) {
            this.$message.error(data.msg);
            this.$router.push("/customer-list");
          }
          if (data.status !== 200) return false;
          this.$message({message: this.$lang.update_success, type: "success"});
        },
        getData: async function () {
          const {data} = await Object(l["t"])(this.id);
          if (data.status === 404) {
            this.$message.error(data.msg);
            this.$router.push("/customer-list");
          }
          if (data.status !== 200) return false;
          this.personInfo = data;
          this.summary = data.summary;
          this.accounts_count = data.accounts_count;
          for (const key in data.invoices) {
            if (key !== "draft" && key !== "overdue" && key !== "collections") {
              this.invoices[key] = data.invoices[key];
            }
          }
          this.unpaid = this.invoices.unpaid;
          this.intotal = data.intotal;
          this.outtotal = data.outtotal;
          this.income = data.income;
          this.credit = data.credit;
          this.host_server = data.host_server;
          for (const key in this.host_server) {
            if (key === "ticket") continue;
            const product = this.host_server[key];
            this.productUseNum = product.active + this.productUseNum;
            this.productTotalNum = Number(product.total.substr(4)) + this.productTotalNum;
            product.ratio = `${this.productUseNum / this.productTotalNum * 100}%`;
            if (product.active === 0) product.ratio = "0%";
          }
          this.other_info = data.other_info;
          this.ticket = data.ticket;
          this.statusSwitch = this.other_info.status === this.$lang.normal;
          this.hosts = data.hosts ? data.hosts.reverse() : data.hosts;
          this.$store.dispatch("addcustomerInfo", data.summary);
        },
        getJwt: async function (event) {
          const popup = window.open("", "_blank");
          const {data} = await Object(l["w"])(this.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          const expires = new Date(Date.now() + 1000 * 7200);
          o.a.set("OrfLcI2IqQItv0vS", data.jwt, {expires, path: "/"});
          localStorage.setItem("OrfLcI2IqQItv0vS", data.jwt);
          if (event && event.button === 0) popup.location = "/clientarea";
        },
