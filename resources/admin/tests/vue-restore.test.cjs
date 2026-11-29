const assert = require('node:assert/strict');
const test = require('node:test');
const {compileTemplate, findRenderPairs, restoreTemplate} = require('../tools/vue-restore.cjs');

test('rebuilds static functions, scoped slots, list bindings, and component model modifiers', () => {
    const original = compileTemplate(`
        <div>
          <div><h1>Static title</h1><p>Static summary</p></div>
          <sample-table>
            <template slot-scope="{ row }">{{ row.description }}</template>
          </sample-table>
          <sample-input v-model.number.trim="form.amount" />
          <ul><li v-for="(item, index) in choices" :key="item.id">{{ index }}:{{ item.text }}</li></ul>
        </div>
    `);
    assert.notEqual(original.staticRenderFns, '[]');
    const restored = restoreTemplate(original);
    assert.equal(restored.reason, null);
    assert.match(restored.template, /<div>\s*<h1>Static title<\/h1>/);
    assert.match(restored.template, /slot-scope="\{ row: row \}"/);
    assert.match(restored.template, /v-model.number.trim="form.amount"/);
    assert.match(restored.template, /v-for="\(item, index\) in choices"/);
});

test('recovers minified keyboard guards and native event prefixes', () => {
    const original = {
        render: `function(){var t=this,e=t.$createElement,r=t._self._c||e;return r("sample-input",{
            on:{"&~!click":function(e){return t.open(e)}},
            nativeOn:{keyup:function(e){return!e.type.indexOf("key")&&t._k(e.keyCode,"enter",13,e.key,"Enter")?null:t.send(e)}}
        })}`
    };
    const restored = restoreTemplate(original);
    assert.equal(restored.reason, null);
    assert.match(restored.template, /@click.capture.once.passive="open\(\$event\)"/);
    assert.match(restored.template, /@keyup.enter.native="send"/);
});

test('preserves scoped normalizer locations and hoisted asset imports', () => {
    const assets = {'img/login.png': 'asset-1'};
    const original = compileTemplate('<div><header><img src="img/login.png"></header><p>{{ notice }}</p></div>', {
        assets, requireName: 'r'
    });
    const factory = `function(m,e,r){var view=${original.render},statics=${original.staticRenderFns};n({},view,statics,!1,null,"1234abcd",null)}`;
    const [pair] = findRenderPairs(factory);
    assert.equal(pair.scopeId, '1234abcd');
    assert.equal(pair.requireName, 'r');
    assert.equal(factory.slice(...pair.renderRange), original.render);
    assert.equal(factory.slice(...pair.staticRange), original.staticRenderFns);
    const restored = restoreTemplate({...original, assets: {'asset-1': 'img/login.png'}, requireName: 'r'});
    assert.equal(restored.reason, null);
    assert.match(restored.template, /src="img\/login.png"/);
    assert.match(restored.staticRenderFns, /r\("asset-1"\)/);
});

test('applies native input model modifiers through the same Vue compiler rules', () => {
    const original = compileTemplate('<div><input v-model.lazy.trim="message">{{ message }}</div>');
    const restored = restoreTemplate(original);
    assert.equal(restored.reason, null);
    assert.match(restored.template, /v-model.lazy.trim="message"/);
});

test('keeps the original source if any render behavior cannot round trip', () => {
    const render = `function(){var t=this,e=t.$createElement,r=t._self._c||e;return r(t.dynamicTag)}`;
    const restored = restoreTemplate({render});
    assert.equal(restored.template, null);
    assert.equal(restored.reason, 'Dynamic render tag');
    assert.equal(restored.render, render);
    assert.equal(restored.staticRenderFns, '[]');

    const customModel = `function(){var t=this,e=t.$createElement,r=t._self._c||e;return r("field",{model:{
        value:t.amount,callback:function(v){t.amount=v*2},expression:"amount"
    }})}`;
    const custom = restoreTemplate({render: customModel});
    assert.equal(custom.template, null);
    assert.equal(custom.reason, 'Recompiled render differs from baseline');
    assert.equal(custom.render, customModel);
});
