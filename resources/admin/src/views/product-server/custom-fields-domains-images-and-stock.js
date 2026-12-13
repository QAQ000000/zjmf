        addCustomFields: function () {
          this.customfields.push({
            name: "",
            value: ""
          });
        },
        removeCustomFields: function (e) {
          this.customfields = this.customfields.filter(function (t, r) {
            return r != e;
          });
        },
        async bmVerify() {
          if (!this.addGroupForm.alias) return;
          this.bmVerifyLoding = true;
          const payload = this.createType == "1"
            ? { alias: this.addGroupForm.alias, id: this.addGroupForm.id }
            : { alias: this.addGroupForm.alias };
          const { data } = await Object(u["a"])(payload);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.isUsed = data.data;
          }
          this.bmVerifyLoding = false;
        },
        copySuc: function () {
          this.$message.success(this.$lang.copu_success);
        },
        calcUrl: function (e, t) {
          var r = this.baseAdd + "/cart?",
            a = "";
          return e && (a += "gid=" + e), t && (a += a ? "&first_gid=" + t : "first_gid=" + t), r + a;
        },
        photoListFunc: function () {
          var e = this,
            t = this.photos.concat(),
            r = t.findIndex(function (t) {
              return t === e.now;
            });
          if (r > -1) {
            var a = t.slice(0, r),
              n = t.slice(r);
            t = [].concat(Object(i["a"])(n), Object(i["a"])(a));
          }
          return t;
        },
        saveClickPicSrc: function (e) {
          this.now = e;
        },
        async editStockHandleClick(product) {
          product.loading = true;
          const { data } = await Object(c["r"])({ id: product.id, qty: product.newQty });
          product.loading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            product.editStock = false;
          }
        },
