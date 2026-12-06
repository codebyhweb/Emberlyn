import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { colors, typography } from '../../theme';

export interface PieSlice {
  label: string;
  value: number;
  color: string;
}

interface MoodPieChartProps {
  slices: PieSlice[];
  size?: number;
}

/**
 * Emotional distribution donut using SVG arc sectors + a legend.
 */
export default function MoodPieChart({ slices, size = 180 }: MoodPieChartProps) {
  const total = slices.reduce((sum, s) => sum + s.value, 0);
  if (total <= 0) {
    return <Text style={styles.empty}>No distribution data yet.</Text>;
  }

  const cx = size / 2;
  const cy = size / 2;
  const r = size / 2 - 4;
  const inner = r * 0.62;

  const polar = (cx: number, cy: number, radius: number, angleDeg: number) => {
    const rad = ((angleDeg - 90) * Math.PI) / 180;
    return { x: cx + radius * Math.cos(rad), y: cy + radius * Math.sin(rad) };
  };

  const sector = (start: number, end: number) => {
    const s = polar(cx, cy, r, start);
    const e = polar(cx, cy, r, end);
    const si = polar(cx, cy, inner, start);
    const ei = polar(cx, cy, inner, end);
    const large = end - start > 180 ? 1 : 0;
    return [
      `M ${s.x.toFixed(2)} ${s.y.toFixed(2)}`,
      `A ${r} ${r} 0 ${large} 1 ${e.x.toFixed(2)} ${e.y.toFixed(2)}`,
      `L ${ei.x.toFixed(2)} ${ei.y.toFixed(2)}`,
      `A ${inner} ${inner} 0 ${large} 0 ${si.x.toFixed(2)} ${si.y.toFixed(2)}`,
      'Z',
    ].join(' ');
  };

  let acc = 0;
  const segments = slices.map((s) => {
    const start = acc;
    acc += (s.value / total) * 360;
    return { ...s, d: sector(start, acc) };
  });

  return (
    <View style={styles.wrap}>
      <Svg width={size} height={size}>
        {segments.map((s, i) => (
          <Path key={i} d={s.d} fill={s.color} />
        ))}
      </Svg>
      <View style={styles.legend}>
        {segments.map((s, i) => (
          <View key={i} style={styles.legendRow}>
            <View style={[styles.swatch, { backgroundColor: s.color }]} />
            <Text style={styles.legendLabel}>{s.label}</Text>
            <Text style={styles.legendValue}>{s.value}</Text>
          </View>
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    alignItems: 'center',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textAlign: 'center',
    paddingVertical: 24,
  },
  legend: {
    marginTop: 8,
    width: '100%',
  },
  legendRow: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 3,
  },
  swatch: {
    width: 12,
    height: 12,
    borderRadius: 3,
    marginRight: 8,
  },
  legendLabel: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.caption,
  },
  legendValue: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
});
