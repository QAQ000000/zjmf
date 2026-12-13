        ticketReceive: async function () {
          this.receiveLoading = true;
          const {data} = await Object(l["s"])({id: this.$route.query.id});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.receiveLoading = false;
            return;
          }
          this.$message.success(data.msg);
          this.receiveLoading = false;
          this.getTicketDetail();
        },
        onOpen: function () {},
        onClose: function () {
          var t = this;
          this.$nextTick(function () {
            t.$refs.transferForm.resetFields(), t.transferVis = !1;
          });
        },
        handelConfirm: function () {
          this.$refs.transferForm.validate(async valid => {
            if (!valid) return;
            this.trDiaLoading = true;
            const {data} = await Object(l["u"])(this.transferFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              this.trDiaLoading = false;
              return;
            }
            this.$message.success(data.msg);
            this.trDiaLoading = false;
            this.onClose();
            this.getTicketDetail();
          });
        },
        clearUid: function () {
          this.formData.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.formData.username = t.username, this.formData.uid = t.id);
        },
        handoverItem: async function () {
          this.handoverItemLoading = true;
          const {data} = await Object(l["t"])({id: this.$route.query.id});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.handoverItemLoading = false;
            return;
          }
          this.handleOptions = data.data.admins;
          this.trDptidOptions = data.data.departments;
          this.transferVis = true;
          this.handoverItemLoading = false;
        },
        querySearchAsync: async function (query, callback) {
          const {data} = await Object(g["f"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
