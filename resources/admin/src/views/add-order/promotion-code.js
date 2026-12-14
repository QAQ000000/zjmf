        async promoCodePage() {
          const { data } = await loadPromotionForm();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.typeOptions = data.type;
        },
        randomPromo(length) {
          const alphabet = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ";
          let promotionCode = "";
          for (let index = 0, size = parseInt(length); index < size; index++) {
            promotionCode += alphabet[Math.floor(alphabet.length * Math.random())];
          }
          if (/^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/.test(promotionCode)) {
            this.promo_codeFormData.code = promotionCode;
          } else {
            this.randomPromo(length);
          }
        },
        async getPromo() {
          const { data } = await generatePromotionCode();
          this.promo_codeFormData.code = data.rand;
        },
        sureHandleClick() {
          this.$refs.promo_codeForm.validate(async valid => {
            if (!valid) return false;
            this.promo_codeFormData.recurring = Boolean(this.promo_codeFormData.recurring);
            this.promoLoading = true;
            const { data } = await saveOrderPromotion(this.promo_codeFormData);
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
