export function serializeSchProdItems(entries) {
    const itemsByKey = new Map();
    const orderedKeys = [];

    for (const [name, value] of entries) {
        if (!name.startsWith('items[')) continue;

        const parts = name.match(/[^[\]]+/g);
        if (!parts || parts[0] !== 'items' || parts.length < 3) continue;

        const rowKey = parts[1];
        if (!itemsByKey.has(rowKey)) {
            itemsByKey.set(rowKey, {});
            orderedKeys.push(rowKey);
        }

        let target = itemsByKey.get(rowKey);
        for (let index = 2; index < parts.length; index += 1) {
            const key = parts[index];
            if (index === parts.length - 1) {
                target[key] = value;
            } else {
                if (!target[key] || typeof target[key] !== 'object') {
                    target[key] = {};
                }
                target = target[key];
            }
        }
    }

    return orderedKeys.map((key) => itemsByKey.get(key));
}
