export function requiresManualSchProdProcess(item) {
    const hasPositiveValue = (value) => value !== ''
        && value !== null
        && value !== undefined
        && Number.isFinite(Number(value))
        && Number(value) > 0;
    const hasNoSetting = Object.prototype.hasOwnProperty.call(item, 'no_setting')
        && !String(item.no_setting ?? '').trim();
    const missingQuantity = Object.prototype.hasOwnProperty.call(item, 'qty_roll')
        && !hasPositiveValue(item.qty_roll);

    return item.production_type === 'trial'
        || hasNoSetting
        || missingQuantity
        || !hasPositiveValue(item.meter)
        || !hasPositiveValue(item.speed);
}

const MINUTES_PER_DAY = 1440;

function timeToMinute(time, dayOffset = 0) {
    const [hour, minute] = time.split(':').map(Number);
    return hour * 60 + minute + Number(dayOffset || 0) * MINUTES_PER_DAY;
}

function formatTime(minute) {
    if (minute === MINUTES_PER_DAY) {
        return '24:00';
    }
    const normalized = ((minute % MINUTES_PER_DAY) + MINUTES_PER_DAY) % MINUTES_PER_DAY;
    return `${String(Math.floor(normalized / 60)).padStart(2, '0')}:${String(normalized % 60).padStart(2, '0')}`;
}

export function getSchProdTimeMinute(time, pauses = [], nextDayEnd = null) {
    let minute = timeToMinute(time);
    const firstNextDayPause = pauses.find((pause) => Number(pause.start_day_offset || 0) > 0);
    const nextDayEndMinute = nextDayEnd ? timeToMinute(nextDayEnd) : 360;
    if (firstNextDayPause && minute <= nextDayEndMinute) {
        minute += MINUTES_PER_DAY;
    }

    return minute;
}

export function getSchProdCalculatedFields(result) {
    const segments = result?.segments ?? [];
    const firstSegment = segments[0];
    if (!firstSegment) return null;

    return {
        preparation: segments.reduce((total, segment) => total + (Number(segment.preparation_minutes) || 0), 0),
        process: result.process_minutes ?? 0,
    };
}

export function getSchProdStandaloneSegments(segments) {
    const standaloneSegments = [];
    let pending = {
        start_time: null,
        finish_time: null,
        preparation_minutes: 0,
        process_minutes: 0,
    };

    segments.forEach((segment) => {
        const preparation = Math.max(0, Math.trunc(Number(segment.preparation_minutes) || 0));
        const process = Math.max(0, Math.trunc(Number(segment.process_minutes) || 0));
        const meter = Number(segment.meter) || 0;
        const hasMeter = segment.meter !== null && segment.meter !== undefined && segment.meter !== '';
        const roll = Number(segment.roll) || 0;
        const hasProductionOutput = hasMeter ? meter > 0 : roll > 0;

        if (process <= 0 || !hasProductionOutput) {
            pending.start_time ??= segment.start_time ?? null;
            pending.finish_time = segment.finish_time ?? null;
            pending.preparation_minutes += preparation;
            pending.process_minutes += process;

            return;
        }

        standaloneSegments.push({
            ...segment,
            process_start_time: segment.process_start_time ?? segment.start_time,
            start_time: pending.start_time ?? segment.start_time,
            preparation_minutes: preparation + pending.preparation_minutes,
            process_minutes: process + pending.process_minutes,
            duration_minutes: preparation + pending.preparation_minutes + process + pending.process_minutes,
        });
        pending = {
            start_time: null,
            finish_time: null,
            preparation_minutes: 0,
            process_minutes: 0,
        };
    });

    if (standaloneSegments.length && (pending.preparation_minutes || pending.process_minutes)) {
        const lastSegment = standaloneSegments[standaloneSegments.length - 1];
        lastSegment.preparation_minutes += pending.preparation_minutes;
        lastSegment.process_minutes += pending.process_minutes;
        lastSegment.duration_minutes = lastSegment.preparation_minutes + lastSegment.process_minutes;
        lastSegment.finish_time = pending.finish_time || lastSegment.finish_time;
    }

    return standaloneSegments;
}

export function hasSchProdPauseGap(segments) {
    const toMinute = (time) => {
        if (typeof time !== 'string' || !/^\d{2}:\d{2}$/.test(time)) return null;
        const [hour, minute] = time.split(':').map(Number);
        return hour * 60 + minute;
    };
    const standaloneSegments = getSchProdStandaloneSegments(segments);

    return standaloneSegments.some((segment, index) => {
        const nextSegment = standaloneSegments[index + 1];
        const finishMinute = toMinute(segment.finish_time);
        const nextStartMinute = toMinute(nextSegment?.process_start_time ?? nextSegment?.start_time);

        return finishMinute !== null && nextStartMinute !== null && nextStartMinute > finishMinute;
    });
}

export function groupSchProdRowsByLineage(rows) {
    const groups = new Map();

    rows.forEach((row) => {
        const sourceUid = row.source_product_uid || row.product_uid;
        if (!sourceUid) return;
        if (!groups.has(sourceUid)) groups.set(sourceUid, []);
        groups.get(sourceUid).push(row);
    });

    return [...groups.entries()]
        .filter(([sourceUid, group]) => (
            group.length > 1 && group.some((row) => row.product_uid === sourceUid)
        ))
        .map(([source_product_uid, group]) => ({ source_product_uid, rows: group }));
}

export function getSchProdUrgentAnchorForPosition(rows, rowIndex) {
    const anchor = rows
        .slice(0, rowIndex)
        .reverse()
        .find((row) => (
            !row.isUrgent
            && row.productionType !== 'trial'
            && row.productUid
            && Number(row.roll) > 0
        ));

    return anchor
        ? { product_uid: anchor.productUid, slot_no: Math.trunc(Number(anchor.roll)) }
        : { product_uid: '', slot_no: 0 };
}

export function calculateSchProdSchedule(items, configuration) {
    const normalSchedule = calculateSchProdScheduleAtStart(
        items,
        configuration,
        configuration.start_time,
    );
    if (configuration.mode !== 'one-shift'
        && normalSchedule.overtime
        && configuration.overtime_start) {
        const overtimeSchedule = calculateSchProdScheduleAtStart(
            items,
            configuration,
            configuration.overtime_start,
        );
        overtimeSchedule.overtime = true;
        return overtimeSchedule;
    }

    return normalSchedule;
}

function calculateSchProdScheduleAtStart(items, configuration, startTime) {
    const pauses = configuration.pauses
        .map((pause) => ({
            ...pause,
            startMinute: timeToMinute(pause.start, pause.start_day_offset),
            endMinute: timeToMinute(pause.end, pause.end_day_offset),
        }))
        .sort((left, right) => left.startMinute - right.startMinute);
    const pauseRows = pauses
        .filter((pause) => pause.always)
        .map(({ start, end, label, class: pauseClass }) => ({
            start_time: start,
            finish_time: end,
            label,
            class: pauseClass,
        }));
    let cursor = timeToMinute(startTime);
    const overtimeEnd = configuration.overtime_end
        ? timeToMinute(configuration.overtime_end, configuration.overtime_end_day_offset)
        : Number.MAX_SAFE_INTEGER;
    const regularEnd = configuration.regular_end
        ? timeToMinute(configuration.regular_end, configuration.regular_end_day_offset)
        : null;
    let blockedStatus = '';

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
    const skipShortIntervalBeforePause = (nextPause, remainingWork) => {
        if (!nextPause) return false;
        const minutesUntilPause = nextPause.startMinute - cursor;
        if (minutesUntilPause < 1 || minutesUntilPause > 3 || remainingWork <= minutesUntilPause) return false;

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
        if (
            Number(item.continuation_index || 0) > 0
            && item.source_product_uid
            && item.start_time
            && configuration.mode !== 'one-shift'
        ) {
            const startMinute = toMinute(item.start_time);
            const finishMinute = item.finish_time
                ? toMinute(item.finish_time)
                : startMinute
                    + Math.max(0, Math.trunc(Number(item.process_minutes) || 0))
                    + Math.max(0, Math.trunc(Number(item.preparation_menit) || 0));
            const start = formatTime(startMinute);
            const finish = formatTime(finishMinute);
            const processMinutes = Math.max(0, Math.trunc(Number(item.process_minutes) || 0));
            const preparationMinutes = Math.max(0, Math.trunc(Number(item.preparation_menit) || 0));
            cursor = Math.max(cursor, finishMinute);
            return {
                start_time: start,
                finish_time: finish,
                time_status: 'scheduled',
                process_minutes: processMinutes,
                preparation_minutes: preparationMinutes,
                duration_minutes: processMinutes + preparationMinutes,
                segments: [{
                    seq: 1,
                    segment_type: 'process',
                    start_time: start,
                    finish_time: finish,
                    meter: item.meter === '' ? null : Number(item.meter),
                    roll: item.roll === '' ? null : Number(item.roll),
                    preparation_minutes: preparationMinutes,
                    process_minutes: processMinutes,
                    duration_minutes: processMinutes + preparationMinutes,
                }],
            };
        }
        if (item.production_type === 'trial') {
            const previousFinish = cursor;
            const startMinute = item.start_time ? toMinute(item.start_time) : cursor;
            const preparation = Math.max(0, Math.trunc(Number(item.preparation_menit) || 0));
            const process = Number(item.process_minutes);
            if (!Number.isFinite(process) || process <= 0) {
                return emptyResult('incomplete');
            }

            const duration = preparation + Math.trunc(process);
            const finishMinute = startMinute + duration;
            const start = formatTime(startMinute);
            const finish = formatTime(finishMinute);
            pauses.forEach((pause) => {
                if (startMinute < pause.endMinute && finishMinute > pause.startMinute) {
                    pauseRows.push({
                        start_time: pause.start,
                        finish_time: pause.end,
                        label: pause.label,
                        class: pause.class,
                    });
                }
            });
            cursor = Math.max(previousFinish, finishMinute);
            blockedStatus = '';
            return {
                start_time: start,
                finish_time: finish,
                time_status: startMinute < previousFinish ? 'overlap' : 'scheduled',
                process_minutes: Math.trunc(process),
                preparation_minutes: preparation,
                duration_minutes: duration,
                segments: [{
                    seq: 1,
                    segment_type: 'process',
                    start_time: start,
                    finish_time: finish,
                    meter: item.meter === '' ? null : Number(item.meter),
                    roll: item.roll === '' ? null : Number(item.roll),
                    preparation_minutes: preparation,
                    process_minutes: Math.trunc(process),
                    duration_minutes: duration,
                }],
            };
        }

        if (blockedStatus) return emptyResult(blockedStatus);

        const manualProcess = requiresManualSchProdProcess(item);
        const meter = item.meter === '' || item.meter === null || item.meter === undefined
            ? null
            : Math.round(Number(item.meter));
        const speed = Number(item.speed);
        const manualProcessDuration = manualProcess ? Number(item.process_minutes) : null;
        if (manualProcess
            ? !Number.isFinite(manualProcessDuration) || manualProcessDuration <= 0
            : meter === null || !Number.isFinite(meter) || meter <= 0 || !Number.isFinite(speed) || speed <= 0) {
            blockedStatus = 'blocked';
            return emptyResult('incomplete');
        }

        skipPauseAtCursor();
        const processDuration = manualProcess
            ? Math.trunc(manualProcessDuration)
            : safeCeil(meter / speed);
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
            if (skipShortIntervalBeforePause(nextPause, remaining)) {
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
            time_status: 'scheduled',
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
        overtime: regularEnd !== null && cursor > regularEnd,
        finish_minute: cursor,
    };
}

export function getSchProdConfigurationForDate(
    configuration,
    scheduleDate,
    shift = null,
    overtimeStart = null,
    overtimeEnd = null,
    scheduleMode = null,
) {
    const isFriday = scheduleDate
        && new Date(`${scheduleDate}T00:00:00`).getDay() === 5;

    let resolvedMode = scheduleMode ?? configuration.mode ?? 'one-shift';
    if (!scheduleMode
        && overtimeStart === '16:00'
        && overtimeEnd?.startsWith?.('24:00')) {
        resolvedMode = 'one-shift';
    }
    const selectedConfiguration = resolvedMode === 'one-shift'
        ? configuration.modes?.['one-shift'] ?? configuration
        : (shift && configuration.shifts?.[shift]) || configuration;

    const resolvedConfiguration = {
        mode: resolvedMode,
        ...selectedConfiguration,
        pauses: selectedConfiguration.pauses.map((pause) => {
            const { friday, ...standardPause } = pause;
            return isFriday ? { ...standardPause, ...friday } : standardPause;
        }),
    };
    if (resolvedMode !== 'one-shift' && shift === 'Shift 2' && overtimeStart) {
        resolvedConfiguration.overtime_start = overtimeStart;
    }
    if (resolvedMode !== 'one-shift' && shift === 'Shift 2' && overtimeEnd) {
        resolvedConfiguration.overtime_end = overtimeEnd;
    }

    return resolvedConfiguration;
}

export function resolveSchProdStartAnchor(
    previousFinish,
    scheduleStart,
    pauses = [],
    nextDayEnd = null,
) {
    let anchorMinute = getSchProdTimeMinute(
        previousFinish || scheduleStart || '00:00',
        pauses,
        nextDayEnd,
    );

    [...pauses]
        .sort((left, right) => timeToMinute(left.start, left.start_day_offset)
            - timeToMinute(right.start, right.start_day_offset))
        .forEach((pause) => {
            const pauseStart = timeToMinute(pause.start, pause.start_day_offset);
            const pauseEnd = timeToMinute(pause.end, pause.end_day_offset);
            if (anchorMinute >= pauseStart && anchorMinute < pauseEnd) {
                anchorMinute = pauseEnd;
            }
        });

    return formatTime(anchorMinute);
}

export function getInitialSchProdPauses(configuration, startTime) {
    if (!startTime) {
        return [];
    }

    const startMinute = getSchProdTimeMinute(
        startTime,
        configuration.pauses,
        configuration.overtime_end,
    );

    return [...configuration.pauses]
        .filter((pause) => timeToMinute(pause.end, pause.end_day_offset) <= startMinute)
        .sort((left, right) => timeToMinute(left.start, left.start_day_offset)
            - timeToMinute(right.start, right.start_day_offset));
}

export function getVisibleSchProdPauses(schedule, configuration, pendingAnchorMinute = null) {
    const pauses = configuration.pauses
        .map((pause) => ({
            ...pause,
            startMinute: timeToMinute(pause.start, pause.start_day_offset),
            endMinute: timeToMinute(pause.end, pause.end_day_offset),
        }))
        .sort((left, right) => left.startMinute - right.startMinute);
    const reachedMinutes = schedule.products.flatMap((product) => [
        product.finish_time,
        ...(product.segments ?? []).map((segment) => segment.finish_time),
    ]).filter(Boolean).map((time) => timeToMinute(time));
    const latestReachedMinute = schedule.finish_minute
        ?? (reachedMinutes.length ? Math.max(...reachedMinutes) : null);
    const regularEnd = configuration.regular_end
        ? timeToMinute(configuration.regular_end, configuration.regular_end_day_offset)
        : null;

    return pauses.filter((pause, index) => {
        const pauseStart = timeToMinute(pause.start, pause.start_day_offset);
        const reachedPause = pendingAnchorMinute !== null
            ? pendingAnchorMinute >= pauseStart
            : regularEnd !== null && pauseStart >= regularEnd
                ? latestReachedMinute !== null && latestReachedMinute > pauseStart
                : latestReachedMinute !== null && latestReachedMinute >= pauseStart - 1;
        if (pause.always || reachedPause) {
            return true;
        }

        const previousPause = pauses[index - 1];
        const previousPauseStart = previousPause
            ? timeToMinute(previousPause.start, previousPause.start_day_offset)
            : null;
        const reachedPreviousPause = previousPauseStart !== null
            && (pendingAnchorMinute !== null
                ? pendingAnchorMinute >= previousPauseStart
                : regularEnd !== null && previousPauseStart >= regularEnd
                    ? latestReachedMinute !== null && latestReachedMinute > previousPauseStart
                    : latestReachedMinute !== null && latestReachedMinute >= previousPauseStart - 1);
        return pause.show_with_previous
            && previousPause
            && latestReachedMinute !== null
            && reachedPreviousPause;
    });
}

export function orderSchProdEvents(productEvents, pauseEvents) {
    const eventStart = (event) => event.startMinute ?? event.start;
    const orderedPauses = [...pauseEvents].sort((left, right) => {
        const leftStart = eventStart(left);
        const rightStart = eventStart(right);
        return typeof leftStart === 'number' && typeof rightStart === 'number'
            ? leftStart - rightStart
            : String(leftStart).localeCompare(String(rightStart));
    });
    const events = [];
    let pauseIndex = 0;

    productEvents.forEach((event) => {
        while (pauseIndex < orderedPauses.length
            && (orderedPauses[pauseIndex].endMinute ?? orderedPauses[pauseIndex].end)
                <= (event.startMinute ?? event.start)) {
            events.push(orderedPauses[pauseIndex]);
            pauseIndex += 1;
        }
        events.push(event);
    });

    events.push(...orderedPauses.slice(pauseIndex));

    return events;
}

export function moveSchProdRow(productRows, row, direction) {
    const index = productRows.indexOf(row);
    const siblingIndex = direction === 'up' ? index - 1 : index + 1;
    const sibling = productRows[siblingIndex];
    const parent = row?.parentNode;

    if (!parent || !sibling || sibling.parentNode !== parent) {
        return false;
    }

    if (direction === 'up') {
        parent.insertBefore(row, sibling);
    } else {
        parent.insertBefore(sibling, row);
    }

    return true;
}

export function reanchorSchProdTrial(row) {
    if (row?.dataset?.productionType !== 'trial') {
        return false;
    }

    const startInput = row.querySelector('[data-field="start_time"]');
    const finishInput = row.querySelector('[data-field="finish_time"]');
    if (!startInput.value) {
        return false;
    }

    startInput.value = '';
    finishInput.value = '';
    row.dataset.trialStartManual = 'false';

    return true;
}
