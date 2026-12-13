const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const viewsDir = path.join(__dirname, '..', 'src', 'views');
const readView = file => fs.readFileSync(path.join(viewsDir, file), 'utf8');

test('promo, customer level and follow status views omit legacy runtime references', () => {
  const files = ['PromoCode.vue', 'PromoCodeAdd.vue', 'CustomerLevel.vue', 'FollowStatus.vue'];
  for (const file of files) {
    assert.doesNotMatch(readView(file), /regeneratorRuntime|\("(?:96cf|1da1)"\)/, file);
  }
});

test('promo loading clears and reports an error when initialization fails', async () => {
  const promoSource = readView('PromoCode.vue');
  const promoInit = promoSource.match(/initPromo: async function \(\) \{[\s\S]*?\n        \},/)[0];
  const promoMethod = new vm.Script(`({${promoInit}})`).runInNewContext({
    i: {h: () => Promise.resolve({data: {status: 500}})},
  }).initPromo;
  const promoCalls = [];
  const promo = {
    type: 'active',
    tableLoading: false,
    tableData: [],
    total: 0,
    $lang: {there_an_error: 'error'},
    $message: {error: message => promoCalls.push(['error', message])},
  };
  await promoMethod.call(promo);

  assert.equal(promo.tableLoading, false);
  assert.deepEqual(promoCalls, [['error', 'error']]);
});

test('follow status loading clears after successful submission', async () => {
  const followSource = readView('FollowStatus.vue');
  const followSubmit = followSource.match(/submitForm: async function \(\) \{[\s\S]*?\n        \},/)[0];
  const followMethod = new vm.Script(`({${followSubmit}})`).runInNewContext({
    i: {g: () => Promise.resolve({data: {status: 200, msg: 'ok'}})},
  }).submitForm;
  const followMessages = [];
  const follow = {
    btnLoading: false,
    search: {uid: 7},
    pageData: {track_status: 2},
    getData: () => {},
    $message: {success: message => followMessages.push(message), error: message => followMessages.push(message)},
  };
  await followMethod.call(follow);

  assert.equal(follow.btnLoading, false);
});
