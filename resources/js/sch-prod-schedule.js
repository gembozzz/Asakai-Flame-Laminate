export function calculateSchProdSchedule(items, configuration) {
    const toMinute = (time) => {
        const [hour, minute] = time.split(':').map(Number);
        return hour * 60 + minute;
    };
    const formatTime = (minute) => `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    const pauses = configuration.pauses
        .map((pause) => ({ ...pause, startMinute: toMinute(pause.start), endMinute: toMinute(pause.end) }))
        .sort((left, right) => left.startMinute - right.startMinute);
    const pauseRows = pauses
        .filter((pause) => pause.always)
        .map(({ start, end, label, class: pauseClass }) => ({
            start_time: start,
            finish_time: end,
            label,
            class: pauseClass,
        }));
    let cursor = toMinute(configuration.start_time);
    const overtimeEnd = toMinute(configuration.overtime_end);
    let blockedStatus = '';
    let overtime = false;

    const skipPauseAtCursor = () => {
        pauses.forEach((pause) => {
            if (cursor >= pause.startMinute && cursor < pause.endMinute) {
                pauseRows.push({
                    start_time: pause.start,
                    finish_time: pause.end,
                    label: pause.label,
                    class: pause.class,
                });
                cursor = pause.endMinute;
            }
        });
    };

    const products = items.map((item) => {
        if (blockedStatus) {
            return { start_time: null, finish_time: null, time_status: blockedStatus, segments: [] };
        }
        const roll = Number(item.roll);
        const speed = Number(item.speed);
        if (!Number.isFinite(roll) || roll < 1 || !Number.isFinite(speed) || speed <= 0) {
            blockedStatus = 'blocked';
            return { start_time: null, finish_time: null, time_status: 'incomplete', segments: [] };
        }

        skipPauseAtCursor();
        if (cursor >= overtimeEnd) {
            blockedStatus = 'needs_reschedule';
            overtime = true;
            return { start_time: null, finish_time: null, time_status: blockedStatus, segments: [] };
        }

        const duration = Math.ceil((roll / speed) * 60);
        let remaining = duration;
        const rawSegments = [];
        while (remaining > 0 && cursor < overtimeEnd) {
            skipPauseAtCursor();
            if (cursor >= overtimeEnd) break;
            const nextPause = pauses.find((pause) => pause.startMinute > cursor);
            const limit = Math.min(nextPause?.startMinute ?? overtimeEnd, overtimeEnd);
            const worked = Math.min(remaining, limit - cursor);
            if (worked <= 0) break;
            rawSegments.push({ startMinute: cursor, finishMinute: cursor + worked, duration: worked });
            cursor += worked;
            remaining -= worked;
        }

        const rollTotal = roll;
        const meterTotal = Number.isFinite(Number(item.meter)) && item.meter !== '' ? Number(item.meter) : null;
        const quantity = Number(item.qty_roll) > 0 ? Number(item.qty_roll) : null;
        let remainingRoll = rollTotal;
        let remainingMeter = meterTotal;
        const segments = [];
        rawSegments.forEach((segment, index) => {
            const last = index === rawSegments.length - 1;
            let segmentRoll = last
                ? remainingRoll
                : Math.min(remainingRoll, Math.floor((segment.duration / duration) * rollTotal + 0.5));
            if (!last && quantity !== null && remainingMeter !== null) {
                segmentRoll = Math.min(segmentRoll, Math.floor(Math.max(remainingMeter, 0) / quantity));
            }
            let meter = last
                ? remainingMeter
                : (quantity !== null && meterTotal !== null
                    ? Math.round((segmentRoll * quantity + Number.EPSILON) * 100) / 100
                    : (meterTotal === null ? null : Math.round(((segment.duration / duration) * meterTotal + Number.EPSILON) * 100) / 100));
            if (meter !== null) remainingMeter = Math.round((remainingMeter - meter + Number.EPSILON) * 100) / 100;
            remainingRoll -= segmentRoll;
            if ((meter ?? 0) <= 0 && segmentRoll <= 0) return;
            segments.push({
                seq: segments.length + 1,
                start_time: formatTime(segment.startMinute),
                finish_time: formatTime(segment.finishMinute),
                meter,
                roll: segmentRoll,
            });
        });

        if (segments.length) {
            const lastIndex = segments.length - 1;
            segments[lastIndex].meter = meterTotal === null
                ? null
                : Math.round((meterTotal - segments.slice(0, lastIndex).reduce((sum, segment) => sum + Number(segment.meter || 0), 0) + Number.EPSILON) * 100) / 100;
            segments[lastIndex].roll = rollTotal - segments.slice(0, lastIndex).reduce((sum, segment) => sum + segment.roll, 0);
        }

        return {
            start_time: rawSegments.length ? formatTime(rawSegments[0].startMinute) : null,
            finish_time: remaining > 0 || !rawSegments.length ? null : formatTime(rawSegments.at(-1).finishMinute),
            time_status: remaining > 0 ? 'needs_reschedule' : 'scheduled',
            segments,
        };
    });

    const uniquePauses = [...new Map(
        pauseRows.map((pause) => [`${pause.start_time}|${pause.finish_time}`, pause]),
    ).values()].sort((left, right) => left.start_time.localeCompare(right.start_time));

    return {
        products,
        pauses: uniquePauses,
        finish_time: products.map((product) => product.finish_time).filter(Boolean).at(-1) ?? null,
        overtime,
    };
}

export function getVisibleSchProdPauses(schedule, configuration) {
    const toMinute = (time) => {
        const [hour, minute] = time.split(':').map(Number);
        return hour * 60 + minute;
    };
    const reachedMinutes = schedule.products.flatMap((product) => [
        product.finish_time,
        ...(product.segments ?? []).map((segment) => segment.finish_time),
    ]).filter(Boolean).map(toMinute);
    const latestReachedMinute = reachedMinutes.length ? Math.max(...reachedMinutes) : null;

    return configuration.pauses.filter((pause) => (
        pause.always || (latestReachedMinute !== null && latestReachedMinute >= toMinute(pause.start))
    ));
}
