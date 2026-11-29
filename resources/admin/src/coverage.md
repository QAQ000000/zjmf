# 后台源码还原覆盖

输入为冻结标签的有效 HTML、Webpack 运行时与 chunk 注册。

| 范围 | 数量 |
| --- | ---: |
| 路由记录 | 229 |
| 有源码入口的路由 | 228 |
| 复编 factory 定义 | 1678 |
| Vue render 对 | 290 |
| 往返验证通过的模板 | 284 |
| 保留的 render | 6 |
| 样式文件 | 171 |
| 挂到单一组件的样式文件 | 146 |
| 有效 CSS Scope ID | 193 |
| 验证通过的 scoped 样式块 | 193 |
| 验证通过的全局样式块 | 16 |
| 独立保留的编译样式块 | 3 |

## 保留的 render

| 源码 | 模块 | render 序号 | Scope | 原因 |
| --- | --- | ---: | --- | --- |
| components/CustomerProductInnerpage~852bc656/1fae.vue | 1fae | 0 | data-v-fceb5584 | Vue compiler rejected template: duplicate attribute: v-if |
| views/EditConfigurableOption1.vue | 46fe | 0 | data-v-727b3ecc | Recompiled render differs from baseline at component.render[3][1].elements[2][3][1].elements[1][1].alternate[3][1].elements[0][3][1].elements[0][3][1].elements[1][1].arguments[1][2][0][1].argument[3][1].arguments[1][2][0][1].argument[3][1].elements[2][1].consequent[3][1].arguments[1][2][0][1].argument[3][1].elements[1][1].arguments[1][2][0][1].argument[2][1].properties[0][2][1].elements[0][1].properties[3][2][1] |
| views/MunualResource.vue | 7179 | 0 | data-v-1c20a84a | Vue compiler rejected template: duplicate attribute: v-if |
| views/CommodityManagement.vue | 29d6 | 0 | data-v-38b9b688 | Recompiled render differs from baseline at component.render[3][1].elements[3][4] |
| views/MyApp.vue | 5fe8 | 0 | data-v-ad5ddace | Vue compiler rejected template: duplicate attribute: v-if |
| views/StatisticalInformation.vue | 167c | 1 | data-v-54d29c10 | Recompiled render differs from baseline at component.render[3][1].elements[1][3][1].elements[0][3][1].elements[6][3][1].elements[0][3][1].elements[0][3][1].elements[1][3][1].elements[0][1].consequent[2][1].properties[0][2][1].properties[0][2][1].callee[1].callee |

## 独立保留的编译样式

| 样式源 | 产物 | 样式块 | 原因 |
| --- | --- | ---: | --- |
| views/BaseInfo.vue | css/BaseInfo~31ecd969.36483496.css | 0 | Selector list merged across scopes |
| views/ThemeTemplate.vue | css/ThemeTemplate~f71cff67.e4e6cc6c.css | 0 | Selector list merged across scopes |
| styles/app~d0ae3f07.vue | css/app~d0ae3f07.188ebac8.css | 1 | Original stylesheet comment spacing |
