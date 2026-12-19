import React, { useEffect, useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createEvent, fetchEvents } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatTime } from '../utils/date';
import { CalendarEvent } from '../types/planner';

type Props = NativeStackScreenProps<RootStackParamList, 'Calendar'>;

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
const EVENT_ICONS: Record<string, string> = {
  date_night: '💖',
  anniversary: '💍',
  birthday: '🎂',
  meeting: '💼',
  travel: '✈️',
  personal: '🧘',
  custom: '📌',
};

function pad(n: number): string {
  return String(n).padStart(2, '0');
}

export default function CalendarScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { events } = useAppSelector((s) => s.planner);

  const [monthOffset, setMonthOffset] = useState(0);
  const [selected, setSelected] = useState(() => new Date());
  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [date, setDate] = useState('');
  const [time, setTime] = useState('');
  const [eventType, setEventType] = useState('date_night');

  const viewDate = useMemo(() => {
    const d = new Date(selected.getFullYear(), selected.getMonth() + monthOffset, 1);
    return d;
  }, [selected, monthOffset]);

  useEffect(() => {
    const from = `${viewDate.getFullYear()}-${pad(viewDate.getMonth() + 1)}-01`;
    const lastDay = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 0).getDate();
    const to = `${viewDate.getFullYear()}-${pad(viewDate.getMonth() + 1)}-${pad(lastDay)}`;
    dispatch(fetchEvents({ from, to }));
  }, [dispatch, viewDate]);

  const dateKey = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

  const eventsByDay = useMemo(() => {
    const map = new Map<string, CalendarEvent[]>();
    events.forEach((event) => {
      const day = String(event.start_datetime).slice(0, 10);
      const list = map.get(day) ?? [];
      list.push(event);
      map.set(day, list);
    });
    return map;
  }, [events]);

  const selectedKey = dateKey(selected);
  const selectedEvents = eventsByDay.get(selectedKey) ?? [];

  // Build the month grid.
  const grid: (Date | null)[] = [];
  const firstDay = new Date(viewDate.getFullYear(), viewDate.getMonth(), 1);
  const startOffset = firstDay.getDay();
  const daysInMonth = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 0).getDate();
  for (let i = 0; i < startOffset; i++) {
    grid.push(null);
  }
  for (let d = 1; d <= daysInMonth; d++) {
    grid.push(new Date(viewDate.getFullYear(), viewDate.getMonth(), d));
  }
  while (grid.length % 7 !== 0) {
    grid.push(null);
  }

  const addEvent = async () => {
    if (!title.trim()) {
      return;
    }
    const day = date.trim() || selectedKey;
    const start = time.trim() ? `${day} ${time.trim()}` : `${day} 18:00:00`;
    await dispatch(createEvent({ title: title.trim(), start_datetime: start, event_type: eventType }));
    setTitle('');
    setTime('');
    setShowForm(false);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Calendar</Text>
        <View style={styles.headerSpacer} />
      </View>

      {/* Month navigation */}
      <View style={styles.monthNav}>
        <Pressable onPress={() => setMonthOffset((o) => o - 1)} style={styles.navButton}>
          <Text style={styles.navText}>‹</Text>
        </Pressable>
        <Text style={styles.monthLabel}>
          {viewDate.toLocaleDateString([], { month: 'long', year: 'numeric' })}
        </Text>
        <Pressable onPress={() => setMonthOffset((o) => o + 1)} style={styles.navButton}>
          <Text style={styles.navText}>›</Text>
        </Pressable>
      </View>

      {/* Weekday header + grid */}
      <View style={styles.weekRow}>
        {WEEKDAYS.map((w) => (
          <Text key={w} style={styles.weekday}>
            {w}
          </Text>
        ))}
      </View>
      <View style={styles.grid}>
        {grid.map((day, index) => {
          if (day === null) {
            return <View key={`empty-${index}`} style={styles.cell} />;
          }
          const key = dateKey(day);
          const hasEvents = (eventsByDay.get(key)?.length ?? 0) > 0;
          const isSelected = key === selectedKey;
          const isToday = key === dateKey(new Date());
          return (
            <Pressable key={key} onPress={() => setSelected(day)} style={styles.cell}>
              <View style={[styles.dayCircle, isSelected && styles.daySelected, isToday && !isSelected && styles.dayToday]}>
                <Text style={[styles.dayText, isSelected && styles.dayTextSelected]}>{day.getDate()}</Text>
              </View>
              {hasEvents ? <View style={styles.dot} /> : null}
            </Pressable>
          );
        })}
      </View>

      {/* Selected day events */}
      <Text style={styles.sectionTitle}>{selected.toLocaleDateString([], { weekday: 'long', month: 'long', day: 'numeric' })}</Text>
      {selectedEvents.length === 0 ? (
        <Text style={styles.empty}>No events this day.</Text>
      ) : (
        selectedEvents.map((event) => (
          <View key={`${event.id}-${event.occurrence ?? 0}`} style={styles.eventRow}>
            <Text style={styles.eventIcon}>{EVENT_ICONS[event.event_type] ?? '📌'}</Text>
            <View style={styles.eventBody}>
              <Text style={styles.eventTitle}>{event.title}</Text>
              <Text style={styles.eventMeta}>
                {event.all_day ? 'All day' : formatTime(event.start_datetime)}
                {event.location ? ` · ${event.location}` : ''}
                {event.recurrence_rule ? ' · 🔁' : ''}
              </Text>
            </View>
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New event</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Date night, trip…" />
          <View style={styles.formRow}>
            <AppTextInput value={date} onChangeText={setDate} placeholder={`Date (${selectedKey})`} autoCapitalize="none" />
            <AppTextInput value={time} onChangeText={setTime} placeholder="Time (18:00)" autoCapitalize="none" />
          </View>
          <View style={styles.typeRow}>
            {Object.entries(EVENT_ICONS).map(([type, icon]) => (
              <Pressable
                key={type}
                onPress={() => setEventType(type)}
                style={[styles.typeChip, eventType === type && styles.typeChipActive]}
              >
                <Text style={styles.typeIcon}>{icon}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Add event" onPress={addEvent} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New event" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
  },
  back: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  backText: {
    color: colors.accent,
    fontSize: 34,
    fontWeight: '300',
    marginTop: -4,
  },
  title: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    textAlign: 'center',
  },
  headerSpacer: {
    width: 40,
  },
  monthNav: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginVertical: spacing.md,
  },
  navButton: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  navText: {
    color: colors.accent,
    fontSize: 24,
  },
  monthLabel: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  weekRow: {
    flexDirection: 'row',
    marginBottom: spacing.xs,
  },
  weekday: {
    flex: 1,
    textAlign: 'center',
    color: colors.textSecondary,
    fontSize: 11,
    fontWeight: '700',
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
  },
  cell: {
    width: '14.28%',
    aspectRatio: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  dayCircle: {
    width: 34,
    height: 34,
    borderRadius: 17,
    alignItems: 'center',
    justifyContent: 'center',
  },
  daySelected: {
    backgroundColor: colors.accent,
  },
  dayToday: {
    borderWidth: 1,
    borderColor: colors.accent,
  },
  dayText: {
    color: colors.textPrimary,
    fontSize: 13,
  },
  dayTextSelected: {
    color: colors.white,
    fontWeight: '700',
  },
  dot: {
    width: 5,
    height: 5,
    borderRadius: 3,
    backgroundColor: colors.accent,
    marginTop: 1,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  eventRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  eventIcon: {
    fontSize: 22,
  },
  eventBody: {
    flex: 1,
  },
  eventTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  eventMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  form: {
    marginTop: spacing.lg,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.xs,
  },
  formRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  typeRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginVertical: spacing.sm,
  },
  typeChip: {
    paddingHorizontal: spacing.sm,
    paddingVertical: 6,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  typeChipActive: {
    borderColor: colors.accent,
    backgroundColor: colors.accentSoft,
  },
  typeIcon: {
    fontSize: 18,
  },
});
