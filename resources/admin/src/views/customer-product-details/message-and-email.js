    }), Object(n["a"])(r, "getMessageTemplate", async function () {
      const {data} = await (0, h.g)({hid: this.hid});
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.msgOptions = data.templates;
      this.sendMsgformData.msgid = data.default.id;
    }), Object(n["a"])(r, "getEmailTemplate", async function () {
      const {data} = await (0, h.e)({hid: this.hid});
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.sendMsgformData.emaid = data.default.id;
    }), Object(n["a"])(r, "getEmail", async function () {
      const {data} = await (0, f.c)("product");
      if (data.status !== 200) {
        this.$message.error(data.msg);
        return;
      }
      this.emailOptions = data.email;
    }), Object(n["a"])(r, "sendDialogOpen", function () {
      this.getMessageTemplate(), this.getEmailTemplate(), this.getEmail();
    }), Object(n["a"])(r, "msgSelectChange", function () {
      this.sendMsgformData.msgid || (this.sendMsgformData.msgtype = 0);
    }), Object(n["a"])(r, "msgCheckChange", function () {
      0 === this.sendMsgformData.msgtype && (this.sendMsgformData.msgid = void 0);
    }), Object(n["a"])(r, "emailSelectChange", function () {
      this.sendMsgformData.emaid || (this.sendMsgformData.ematype = 0);
    }), Object(n["a"])(r, "emailCheckChange", function () {
      0 === this.sendMsgformData.ematype && (this.sendMsgformData.emaid = void 0);
    }), Object(n["a"])(r, "sendMsgHandleClick", function () {
      this.$refs.sendMsgForm.validate(async valid => {
        if (!valid) return false;
        this.sendMsgformData.hid = this.$route.query.hid ? Number(this.$route.query.hid) : "";
        this.submitLoading = true;
        const {data} = await (0, h.h)(this.sendMsgformData);
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.sendMsgVisible = false;
        }
        this.submitLoading = false;
      });
