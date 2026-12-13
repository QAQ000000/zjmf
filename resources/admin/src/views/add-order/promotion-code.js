        async promoCodePage() {
          const { data } = await (0, i.r)();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.typeOptions = data.type;
        },
        randomPromo: function (e) {
          for (var t = "", r = parseInt(e), o = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], n = 0; n < r; n++) {
            var a = Math.floor(62 * Math.random());
            t += o[a];
          }
          var i = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            s = new RegExp(i);
          s.test(t) ? this.promo_codeFormData.code = t : this.randomPromo(e);
        },
        async getPromo() {
          const { data } = await (0, c.g)();
          this.promo_codeFormData.code = data.rand;
        },
        sureHandleClick() {
          this.$refs.promo_codeForm.validate(async valid => {
            if (!valid) return false;
            this.promo_codeFormData.recurring = Boolean(this.promo_codeFormData.recurring);
            this.promoLoading = true;
            const { data } = await (0, i.d)(this.promo_codeFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getOrderCreatePageInfo();
              this.promo_codeDialogVisiable = false;
              this.formData.promo_code = this.promo_codeFormData.code;
              this.orderGetTotal();
            }
            this.promoLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.promo_codeForm.resetFields();
        },
