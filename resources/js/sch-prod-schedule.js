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

    const emptyResult = (timeStatus) => ({
        start_time: null,
        finish_time: null,
        time_status: timeStatus,
        process_minutes: null,
        preparation_minutes: 0,
        duration_minutes: null,
        segments: [],
    });

    const safeCeil = (value) => Math.ceil(Math.max(1, value - 1e-9));
    const products = items.map((item) => {
        if (blockedStatus) return emptyResult(blockedStatus);

        const meter = Number(item.meter);
        const speed = Number(item.speed);
        if (item.meter === '' || !Number.isFinite(meter) || meter <= 0 || !Number.isFinite(speed) || speed <= 0) {
            blockedStatus = 'blocked';
            return emptyResult('incomplete');
        }

        skipPauseAtCursor();
        if (cursor >= overtimeEnd) {
            blockedStatus = 'needs_reschedule';
            overtime = true;
            return emptyResult(blockedStatus);
        }

        const processDuration = safeCeil(meter / speed);
        const preparationDuration = Number.isFinite(Number(item.preparation_menit))
            ? Math.max(0, Math.trunc(Number(item.preparation_menit)))
            : 0;
        const duration = processDuration + preparationDuration;
        let remaining = duration;
        const rawSegments = [];

        [
            ['preparation', preparationDuration],
            ['process', processDuration],
        ].forEach(([segmentType, phaseDuration]) => {
            let phaseRemaining = phaseDuration;
            while (phaseRemaining > 0 && cursor < overtimeEnd) {
                skipPauseAtCursor();
                if (cursor >= overtimeEnd) break;
                const nextPause = pauses.find((pause) => pause.startMinute > cursor);
                const limit = Math.min(nextPause?.startMinute ?? overtimeEnd, overtimeEnd);
                const worked = Math.min(phaseRemaining, limit - cursor);
                if (worked <= 0) break;
                const previousSegment = rawSegments.at(-1);
                if (previousSegment?.finishMinute === cursor) {
                    previousSegment.finishMinute += worked;
                    previousSegment.duration += worked;
                    if (segmentType === 'process') previousSegment.process_minutes += worked;
                } else {
                    rawSegments.push({
                        startMinute: cursor,
                        finishMinute: cursor + worked,
                        duration: worked,
                        process_minutes: segmentType === 'process' ? worked : 0,
                    });
                }
                cursor += worked;
                phaseRemaining -= worked;
                remaining -= worked;
            }
        });

        const rollTotal = item.roll !== null
            && item.roll !== undefined
            && item.roll !== ''
            && Number.isFinite(Number(item.roll))
            ? Number(item.roll)
            : null;
        const meterTotal = meter;
        let remainingRoll = rollTotal;
        let remainingMeter = meterTotal;
        const processSegmentCount = rawSegments.filter((segment) => segment.process_minutes > 0).length;
        let processSegmentIndex = 0;
        const segments = rawSegments.map((segment, index) => {
            const hasProcess = segment.process_minutes > 0;
            if (hasProcess) processSegmentIndex += 1;
            const lastProcessSegment = hasProcess && processSegmentIndex === processSegmentCount;
            const roll = rollTotal === null
                ? null
                : (!hasProcess
                    ? 0
                    : (lastProcessSegment
                        ? remainingRoll
                        : Math.min(remainingRoll, Math.floor((segment.process_minutes / processDuration) * rollTotal + 0.5))));
            const segmentMeter = !hasProcess
                ? 0
                : (lastProcessSegment
                    ? remainingMeter
                    : Math.min(
                        Math.max(remainingMeter, 0),
                        Math.round(((segment.process_minutes / processDuration) * meterTotal + Number.EPSILON) * 100) / 100,
                    ));
            remainingMeter = Math.round((remainingMeter - segmentMeter + Number.EPSILON) * 100) / 100;
            if (roll !== null) remainingRoll -= roll;

            return {
                seq: index + 1,
                segment_type: 'process',
                start_time: formatTime(segment.startMinute),
                finish_time: formatTime(segment.finishMinute),
                meter: segmentMeter,
                roll,
            };
        });

        return {
            start_time: rawSegments.length ? formatTime(rawSegments[0].startMinute) : null,
            finish_time: remaining > 0 || !rawSegments.length ? null : formatTime(rawSegments.at(-1).finishMinute),
            time_status: remaining > 0 ? 'needs_reschedule' : 'scheduled',
            process_minutes: processDuration,
            preparation_minutes: preparationDuration,
            duration_minutes: duration,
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
