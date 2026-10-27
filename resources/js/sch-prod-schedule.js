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
    const skipShortIntervalBeforePause = (nextPause) => {
        if (!nextPause) return false;
        const minutesUntilPause = nextPause.startMinute - cursor;
        if (minutesUntilPause < 1 || minutesUntilPause > 3) return false;

        pauseRows.push({
            start_time: nextPause.start,
            finish_time: nextPause.end,
            label: nextPause.label,
            class: nextPause.class,
        });
        cursor = nextPause.endMinute;
        skipPauseAtCursor();

        return true;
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

        const meter = Math.round(Number(item.meter));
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
        const preparationPlan = Array.isArray(item.preparation_segments)
            ? item.preparation_segments.map((minutes) => Math.max(0, Math.trunc(Number(minutes) || 0)))
            : [preparationDuration];
        const totalPreparation = preparationPlan.reduce((total, minutes) => total + minutes, 0);
        const duration = processDuration + totalPreparation;
        let preparationRemaining = totalPreparation;
        let processRemaining = processDuration;
        let remaining = preparationRemaining + processRemaining;
        const rawSegments = [];
        let windowIndex = 0;
        let carriedPreparation = 0;

        while ((preparationRemaining > 0 || processRemaining > 0) && cursor < overtimeEnd) {
            const beforePause = cursor;
            skipPauseAtCursor();
            if (cursor > beforePause) windowIndex += 1;
            if (cursor >= overtimeEnd) break;

            const nextPause = pauses.find((pause) => pause.startMinute > cursor);
            const plannedPreparation = preparationPlan[windowIndex] ?? 0;
            preparationPlan[windowIndex] = 0;
            if (skipShortIntervalBeforePause(nextPause)) {
                carriedPreparation += plannedPreparation;
                windowIndex += 1;
                continue;
            }

            const limit = Math.min(nextPause?.startMinute ?? overtimeEnd, overtimeEnd);
            const available = limit - cursor;
            const preparationToSchedule = carriedPreparation + plannedPreparation;
            const workedPreparation = Math.min(preparationToSchedule, available);
            carriedPreparation = preparationToSchedule - workedPreparation;
            const workedProcess = Math.min(processRemaining, available - workedPreparation);
            const worked = workedPreparation + workedProcess;

            if (worked === 0) {
                if (nextPause) {
                    cursor = nextPause.startMinute;
                    continue;
                }
                break;
            }

            rawSegments.push({
                startMinute: cursor,
                finishMinute: cursor + worked,
                duration: worked,
                preparation_minutes: workedPreparation,
                process_minutes: workedProcess,
            });
            cursor += worked;
            preparationRemaining -= workedPreparation;
            processRemaining -= workedProcess;
            remaining = preparationRemaining + processRemaining;
        }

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
                        Math.round((segment.process_minutes / processDuration) * meterTotal),
                    ));
            remainingMeter -= segmentMeter;
            if (roll !== null) remainingRoll -= roll;

            return {
                seq: index + 1,
                segment_type: 'process',
                start_time: formatTime(segment.startMinute),
                finish_time: formatTime(segment.finishMinute),
                meter: segmentMeter,
                roll,
                preparation_minutes: segment.preparation_minutes,
                process_minutes: segment.process_minutes,
                duration_minutes: segment.duration,
            };
        });

        return {
            start_time: rawSegments.length ? formatTime(rawSegments[0].startMinute) : null,
            finish_time: remaining > 0 || !rawSegments.length ? null : formatTime(rawSegments.at(-1).finishMinute),
            time_status: remaining > 0 ? 'needs_reschedule' : 'scheduled',
            process_minutes: processDuration,
            preparation_minutes: totalPreparation,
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
