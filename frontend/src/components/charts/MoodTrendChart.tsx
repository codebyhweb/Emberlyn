import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Line, Polyline, Rect } from 'react-native-svg';
import { colors, typography } from '../../theme';

export interface TrendPoint {
  date: string;
  value: number; // -1..1 (mood valence)
}

interface MoodTrendChartProps {
  data: TrendPoint[];
  width?: number;
  height?: number;
}

/**
 * Daily mood valence chart: thin bars (green/red) with an overlaid trend line.
 */
export default function MoodTrendChart({ data, width = 340, height = 150 }: MoodTrendChartProps) {
  const pad = 12;
  const chartW = width - pad * 2;
  const chartH = height - pad * 2 - 16;
  const yOf = (v: number) => pad + (1 - (v + 1) / 2) * chartH;
  const baselineY = yOf(0);
  const step = data.length > 1 ? chartW / (data.length - 1) : 0;
  const xOf = (i: number) => pad + (data.length === 1 ? chartW / 2 : i * step);
  const barW = Math.max(3, (chartW / data.length) * 0.5);

  const points = data.map((d, i) => `${xOf(i).toFixed(1)},${yOf(d.value).toFixed(1)}`).join(' ');

  return (
    <View style={styles.wrap}>
      {data.length === 0 ? (
        <Text style={styles.empty}>No mood data yet — check in to start your chart.</Text>
      ) : (
        <Svg width={width} height={height}>
          <Line x1={pad} y1={baselineY} x2={width - pad} y2={baselineY} stroke={colors.border} strokeDasharray="4 4" />
          {data.map((d, i) => {
            const y = yOf(d.value);
            const top = Math.min(y, baselineY);
            const h = Math.abs(y - baselineY);
            return (
              <Rect
                key={i}
                x={xOf(i) - barW / 2}
                y={top}
                width={barW}
                height={Math.max(1, h)}
                rx={1}
                fill={d.value >= 0 ? colors.success : colors.danger}
                opacity={0.35}
              />
            );
          })}
          {data.length > 1 ? (
            <Polyline points={points} fill="none" stroke={colors.accent} strokeWidth={2} strokeLinejoin="round" />
          ) : null}
          {data.map((d, i) => (
            <Circle key={`dot-${i}`} cx={xOf(i)} cy={yOf(d.value)} r={3} fill={colors.accent} />
          ))}
        </Svg>
      )}
      {data.length > 0 ? (
        <View style={styles.labels}>
          <Text style={styles.label}>{data[0].date}</Text>
          <Text style={styles.label}>{data[data.length - 1].date}</Text>
        </View>
      ) : null}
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
  labels: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    width: '100%',
    paddingHorizontal: 8,
    marginTop: 2,
  },
  label: {
    color: colors.textSecondary,
    fontSize: 11,
  },
});
