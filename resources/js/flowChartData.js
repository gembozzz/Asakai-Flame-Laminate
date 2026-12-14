export const sourceDefectTotals = (data, source) => {
    if (!Array.isArray(data.types) || !Array.isArray(data[source])) {
        throw new Error('Format data defect per sumber tidak valid.');
    }

    return data.types.flatMap((type, index) => {
        const buckets = data[source][index];
        if (!Array.isArray(buckets)) {
            throw new Error('Format data qty defect per sumber tidak valid.');
        }

        const total = buckets.reduce((sum, value) => sum + Number(value || 0), 0);
        return total > 0 ? [{ index, type, total }] : [];
    });
};
