        onRemarkEditorReady: function (t) {},
        onRemarkEditorBlur: function () {},
        onRemarkEditorFocus: function () {},
        onRemarkEditorChange: function () {},
        addTicketNoteHandleClick: async function () {
          this.btnLoading = true;
          const {data} = await Object(l["a"])({id: this.id, content: this.remarkContent});
          this.$message.success(data.msg);
          if (data.status === 200) {
            this.getTicketDetail();
            this.remarkContent = "";
          }
          this.btnLoading = false;
        },
        getAddPageInfoList: async function () {
          const {data} = await Object(l["j"])({tid: this.$route.query.tid});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.dptidOptions = data.data.department;
          this.formData.username = data.data?.client.username;
          this.formData.uid = data.data?.client.id;
          this.uidOptions = data.data.client;
          this.flagOptions = data.data.client;
        },
        submitForm: async function () {
          this.formData.id = Number(this.id);
          this.btnLoading = true;
          const {data} = await Object(l["h"])(this.$qs.stringify(this.formData));
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.getTicketDetail();
            this.getAddPageInfoList();
            this.getStatus();
          } else {
            this.$message.error(data.msg);
          }
          this.btnLoading = false;
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        editReplayHandleClick: function (t, e, a) {
          var r = this,
            n = this.replyList;
          this.replyList = [], (n || []).forEach(function (e) {
            "edit" === a ? e.id === t ? e.showInfo = !1 : e.showInfo = !0 : "cancel" === a && (e.showInfo = !0), r.replyList.push(e);
          }), this.content = this.$safeEditorHtml(e);
        },
        editTicketReplyHandleClick: async function (id, type) {
          const {data} = await Object(l["i"])({id, content: this.content, type});
          if (data.status === 200) {
            this.$message.success(this.$lang.save_successfully);
            this.getTicketDetail();
          } else {
            this.$message.error(data.msg);
          }
        },
        deleteTicketReply: function (id, type) {
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            if (type !== "r" && type !== "n") return;
            const {data} = await Object(l[type === "r" ? "e" : "d"])({id});
            if (data.status === 200) {
              this.getTicketDetail();
            } else {
              this.$message.warning(data.msg);
            }
          }).catch(() => {});
        },
        replyIconHandleClick: function () {
          this.activeName = "addReplyTab";
        },
        showAttachment: function (t) {
          window.open("http://" + t);
        },
        downAttachment: async function (id, type, index) {
          const {data} = await Object(l["g"])({id, type, index});
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            open(data.data.filename);
          }
        },
