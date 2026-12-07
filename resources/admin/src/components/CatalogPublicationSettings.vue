<template>
  <section class="catalog-publication-settings" style="margin-top:20px">
    <el-divider content-position="left">公开介绍与搜索展示</el-divider>
    <el-form-item label="公开介绍页">
      <el-radio-group size="small" :value="settings.publish_mode" @input="change('publish_mode', $event)">
        <template v-if="isGroup">
          <el-radio label="off">关闭</el-radio>
          <el-radio label="on">开启</el-radio>
        </template>
        <template v-else>
          <el-radio label="inherit">跟随商品分组</el-radio>
          <el-radio label="off">关闭此商品</el-radio>
        </template>
      </el-radio-group>
      <div class="publication-hint" style="color:#909399;font-size:12px;line-height:20px;margin-top:4px">{{ isGroup ? '开启后，分组及跟随分组的商品可供游客浏览。' : '分组关闭时，商品不会单独公开。' }}</div>
      <a v-if="pageUrl" :href="pageUrl" target="_blank" rel="noopener">查看公开介绍页</a>
    </el-form-item>
    <el-form-item :label="isGroup ? '分组搜索标题' : '商品搜索标题'">
      <el-input size="small" :value="settings.seo_title" clearable placeholder="留空使用默认标题"
        @input="change('seo_title', $event)" />
    </el-form-item>
    <el-form-item :label="isGroup ? '分组搜索描述' : '商品搜索描述'">
      <el-input size="small" type="textarea" :rows="3" :value="settings.seo_description"
        placeholder="留空使用默认描述" @input="change('seo_description', $event)" />
    </el-form-item>
    <el-form-item :label="isGroup ? '公共关键词' : '追加关键词'">
      <el-input size="small" :value="settings.seo_keywords" placeholder="多个关键词用逗号分隔"
        @input="change('seo_keywords', $event)" />
      <div v-if="!isGroup" class="publication-hint" style="color:#909399;font-size:12px;line-height:20px;margin-top:4px">在分组公共关键词后追加此商品的关键词。</div>
    </el-form-item>
    <template v-if="isGroup">
      <el-form-item label="商品标题模板">
        <el-input size="small" :value="settings.product_title_template" placeholder="{product_name} - {group_name} | {site_name}"
          @input="change('product_title_template', $event)" />
      </el-form-item>
      <el-form-item label="商品描述模板">
        <el-input size="small" type="textarea" :rows="2" :value="settings.product_description_template" placeholder="{product_name}：{group_description}"
          @input="change('product_description_template', $event)" />
        <div class="publication-hint" style="color:#909399;font-size:12px;line-height:20px;margin-top:4px">支持变量：{product_name} 商品名称、{group_name} 分组名称、{site_name} 站点名称、{group_description} 分组描述。</div>
      </el-form-item>
    </template>
    <el-form-item label="补充介绍">
      <el-input type="textarea" :rows="6" :value="settings.content_markdown"
        placeholder="支持 Markdown，可填写适用场景、配置说明及常见问题"
        @input="change('content_markdown', $event)" />
      <div class="publication-hint" style="color:#909399;font-size:12px;line-height:20px;margin-top:4px">游客价格采用默认币种，并随商品价格自动更新。这里仅编辑补充文案。</div>
    </el-form-item>
  </section>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  exports.values = (source, entity = 'group') => {
    const input = source && typeof source === 'object' && !Array.isArray(source) ? source : {};
    const defaults = {
      publish_mode: entity === 'group' ? 'off' : 'inherit',
      seo_title: '', seo_description: '', seo_keywords: '', content_markdown: ''
    };
    if (entity === 'group') Object.assign(defaults, {
      product_title_template: '{product_name} - {group_name} | {site_name}',
      product_description_template: '{product_name}：{group_description}'
    });
    return Object.fromEntries(Object.entries(defaults).map(([key, fallback]) => [key,
      typeof input[key] === 'string' ? input[key] : fallback]));
  };
  exports.default = {
    name: 'CatalogPublicationSettings',
    props: {
      value: {type: Object, default: undefined},
      entity: {type: String, default: 'group'},
      recordId: {type: [Number, String], default: undefined}
    },
    computed: {
      isGroup() { return this.entity === 'group'; },
      settings() { return exports.values(this.value, this.entity); },
      pageUrl() {
        return Number.isSafeInteger(Number(this.recordId)) && Number(this.recordId) > 0
          ? '/catalog/' + (this.isGroup ? 'groups/' : 'products/') + this.recordId : '';
      }
    },
    methods: {
      change(field, value) { this.$emit('input', {...this.settings, [field]: value}); }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
