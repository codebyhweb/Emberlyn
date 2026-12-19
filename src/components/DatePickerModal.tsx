import React, { useMemo, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { MaterialCommunityIcons } from '@expo/vector-icons';

const WEEKDAYS = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
const MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

const toISODate = (d: Date) => {
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${m}-${day}`;
};

const daysInMonth = (y: number, m: number) => new Date(y, m + 1, 0).getDate();
const firstWeekday = (y: number, m: number) => new Date(y, m, 1).getDay();

interface DatePickerModalProps {
  visible: boolean;
  /** Selected date as YYYY-MM-DD (or '' when unset). */
  value: string;
  onSelect: (iso: string) => void;
  onClose: () => void;
  maximumDate?: Date;
}

/** Lightweight custom date picker — a calendar sheet modal, no native deps. */
export default function DatePickerModal({ visible, value, onSelect, onClose, maximumDate }: DatePickerModalProps) {
  const [cursor, setCursor] = useState(() => (value ? new Date(`${value}T00:00:00`) : new Date()));

  const year = cursor.getFullYear();
  const month = cursor.getMonth();
  const days = daysInMonth(year, month);
  const offset = firstWeekday(year, month);
  const todayIso = toISODate(new Date());
  const maxIso = maximumDate ? toISODate(maximumDate) : null;

  const cells = useMemo(() => {
    const arr: (number | null)[] = [];
    for (let i = 0; i < offset; i++) arr.push(null);
    for (let d = 1; d <= days; d++) arr.push(d);
    return arr;
  }, [offset, days]);

  const go = (delta: number) => setCursor((c) => new Date(c.getFullYear(), c.getMonth() + delta, 1));

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onClose}>
      <Pressable style={styles.backdrop} onPress={onClose}>
        <Pressable style={styles.sheet} onPress={() => {}}>
          <View style={styles.handle} />

          <View style={styles.header}>
            <TouchableOpacity onPress={() => go(-1)} hitSlop={8} style={styles.navBtn}>
              <MaterialCommunityIcons name="chevron-left" size={22} color="#EEF7F2" />
            </TouchableOpacity>
            <Text style={styles.title}>
              {MONTHS[month]} {year}
            </Text>
            <TouchableOpacity onPress={() => go(1)} hitSlop={8} style={styles.navBtn}>
              <MaterialCommunityIcons name="chevron-right" size={22} color="#EEF7F2" />
            </TouchableOpacity>
          </View>

          <View style={styles.weekRow}>
            {WEEKDAYS.map((w) => (
              <Text key={w} style={styles.weekday}>{w}</Text>
            ))}
          </View>

          <View style={styles.grid}>
            {cells.map((d, i) => {
              if (d === null) return <View key={`e${i}`} style={styles.cell} />;
              const iso = toISODate(new Date(year, month, d));
              const selected = iso === value;
              const isToday = iso === todayIso;
              const disabled = maxIso !== null && iso > maxIso;
              return (
                <TouchableOpacity
                  key={iso}
                  disabled={disabled}
                  style={[styles.cell, selected && styles.cellSelected]}
                  onPress={() => {
                    onSelect(iso);
                    onClose();
                  }}
                >
                  <Text
                    style={[
                      styles.day,
                      selected && styles.daySelected,
                      isToday && !selected && styles.dayToday,
                      disabled && styles.dayDisabled,
                    ]}
                  >
                    {d}
                  </Text>
                </TouchableOpacity>
              );
            })}
          </View>

          <View style={styles.footer}>
            <TouchableOpacity style={styles.footerBtn} onPress={() => { onSelect(''); onClose(); }}>
              <Text style={styles.footerBtnText}>Clear</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.footerBtn} onPress={() => { onSelect(todayIso); onClose(); }}>
              <Text style={styles.footerBtnText}>Today</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.doneBtn} onPress={onClose}>
              <Text style={styles.doneText}>Done</Text>
            </TouchableOpacity>
          </View>
        </Pressable>
      </Pressable>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: {
    flex: 1,
    backgroundColor: 'rgba(0,0,0,0.6)',
    justifyContent: 'flex-end',
  },
  sheet: {
    backgroundColor: '#0E1A14',
    borderTopLeftRadius: 26,
    borderTopRightRadius: 26,
    paddingHorizontal: 20,
    paddingTop: 10,
    paddingBottom: 34,
  },
  handle: {
    alignSelf: 'center',
    width: 40,
    height: 4,
    borderRadius: 2,
    backgroundColor: 'rgba(255,255,255,0.15)',
    marginBottom: 14,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 12,
  },
  navBtn: {
    width: 36,
    height: 36,
    borderRadius: 18,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(255,255,255,0.05)',
  },
  title: {
    color: '#F2FBF7',
    fontSize: 16,
    fontWeight: '700',
    fontFamily: 'PlusJakartaSans_600SemiBold',
  },
  weekRow: {
    flexDirection: 'row',
    marginBottom: 6,
  },
  weekday: {
    width: '14.28%',
    textAlign: 'center',
    color: 'rgba(200,224,214,0.45)',
    fontSize: 12,
    fontWeight: '600',
    fontFamily: 'PlusJakartaSans_400Regular',
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
  },
  cell: {
    width: '14.28%',
    alignItems: 'center',
    paddingVertical: 6,
  },
  day: {
    width: 36,
    height: 36,
    borderRadius: 18,
    textAlign: 'center',
    lineHeight: 36,
    color: '#EEF7F2',
    fontSize: 14,
    fontFamily: 'PlusJakartaSans_400Regular',
    overflow: 'hidden',
  },
  daySelected: {
    backgroundColor: '#10B981',
    color: '#04120C',
    fontWeight: '700',
  },
  dayToday: {
    borderWidth: 1,
    borderColor: 'rgba(52,211,153,0.6)',
  },
  dayDisabled: {
    color: 'rgba(200,224,214,0.2)',
  },
  footer: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    marginTop: 14,
  },
  footerBtn: {
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.05)',
    borderWidth: 1,
    borderColor: 'rgba(52,211,153,0.25)',
  },
  footerBtnText: {
    color: '#34D399',
    fontSize: 13,
    fontWeight: '600',
    fontFamily: 'PlusJakartaSans_400Regular',
  },
  doneBtn: {
    marginLeft: 'auto',
    paddingHorizontal: 20,
    paddingVertical: 11,
    borderRadius: 999,
    backgroundColor: '#10B981',
  },
  doneText: {
    color: '#04120C',
    fontSize: 14,
    fontWeight: '700',
    fontFamily: 'PlusJakartaSans_600SemiBold',
  },
});
