        onReplyEditorReady: function (t) {},
        onReplyEditorBlur: function () {},
        onReplyEditorFocus: function () {},
        onReplyEditorChange: function () {},
        replyHandleClick: async function () {
          const iterator = Object(s["a"])(this.$refs.attachment.uploadFiles);
          try {
            iterator.s();
            for (let file = iterator.n(); !file.done; file = iterator.n()) {
              if (file.value.status != "success") {
                return this.$message.error(this.$lang.delete_attachment_submitting);
              }
            }
          } catch (error) {
            iterator.e(error);
          } finally {
            iterator.f();
          }
          this.btnLoading = true;
          const {data} = await Object(l["q"])({
            id: this.id,
            content: this.replyContent,
            attachment: this.attachmentfileList
          });
          if (data.status === 200) {
            this.getTicketDetail();
            this.replyContent = "";
            this.$message.success(data.msg);
            this.$refs.attachment.clearFiles();
            this.attachmentfileList = [];
            this.$router.go(-1);
          } else {
            this.$message.error(data.msg);
          }
          this.btnLoading = false;
        },
        replyAndCloseHandleClick: async function () {
          const iterator = Object(s["a"])(this.$refs.attachment.uploadFiles);
          try {
            iterator.s();
            for (let file = iterator.n(); !file.done; file = iterator.n()) {
              if (file.value.status != "success") {
                return this.$message.error(this.$lang.delete_attachment_submitting);
              }
            }
          } catch (error) {
            iterator.e(error);
          } finally {
            iterator.f();
          }
          this.racBtnLoding = true;
          const {data} = await Object(l["q"])({
            id: this.id,
            content: this.replyContent,
            attachment: this.attachmentfileList
          });
          if (data.status === 200) {
            this.closeTicketHandler();
          } else {
            this.$message.error(data.msg);
            this.racBtnLoding = false;
          }
        },
        closeTicketHandler: async function () {
          const {data} = await Object(l["c"])({id: [this.id]});
          if (data.status === 200) {
            this.$router.go(-1);
          } else {
            this.$message.warning(data.msg);
          }
          this.racBtnLoding = false;
        },
