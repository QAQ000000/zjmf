function navigation(items) {
    return items.map(item => ({...item, navigation: {presentation: 'sidebar', target: 'internal', ...item.navigation},
        ...(item.list === undefined ? {} : {list: navigation(item.list)})}));
}
module.exports = {navigation};
