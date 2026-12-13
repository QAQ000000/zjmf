    h = {
      data: function () {
        return {
          loading: !1,
          groupData: {
            select: [],
            selectno: []
          },
          defaultProps: {
            children: "child",
            label: "name"
          }
        };
      },
      created: function () {
        this.getProductDown();
      },
      mounted: function () {},
      methods: {
        handleNodeClick: function (e) {
          0 === e.parentid || this.addFile(e);
        },
        addFile: async function (file) {
          this.loading = true;
          const { data } = await Object(o["A"])({
            id: this.$route.query.id,
            adddl: file.id
          });
          if (200 === data.status) {
            this.$message.success(data.msg);
            this.getProductDown();
          } else {
            this.$message.error(data.msg);
          }
          this.loading = false;
        },
        delFile: async function (file) {
          this.loading = true;
          const { data } = await Object(o["A"])({
            id: this.$route.query.id,
            remdl: file.id
          });
          if (200 === data.status) {
            this.$message.success(data.msg);
            this.getProductDown();
          } else {
            this.$message.error(data.msg);
          }
          this.loading = false;
        },
        getProductDown: async function () {
          const { data } = await Object(o["v"])(this.$route.query.id);
          this.groupData = data.data;
        }
      },
      computed: {},
      watch: {}
    },
