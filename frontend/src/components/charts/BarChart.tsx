import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Svg, { Rect } from 'react-native-svg';
import { colors, typography } from '../../theme';

export interface BarPoint {
  label: string;
  value: number;
}

interface BarChartProps {
  data: BarPoint[];
  width?: number;
  height?: number;
  color?: string;
}

/**
 * Simple vertical bar chart for spending trends / monthly comparison.
 */
export default function BarChart({ data, width = 340, height = 150, color = colors.accent }: BarChartProps) {
  if (data.length === 0) {
    return <Text style={styles.empty}>No data yet.</Text>;
  }
  const max = Math.max(...data.map((d) => d.value), 1);
  const pad = 12;
  const chartH = height - 26;
  const slot = (width - pad * 2) / data.length;
  const barW = Math.min(28, slot * 0.6);

  return (
    <View style={styles.wrap}>
      <Svg width={width} height={height}>
        {data.map((d, i) => {
          const h = (d.value / max) * (chartH - pad);
          const x = pad + i * slot + (slot - barW) / 2;
          const y = height - 24 - h;
          return <Rect key={i} x={x} y={y} width={barW} height={Math.max(2, h)} rx={3} fill={color} />;
        })}
      </Svg>
      <View style={styles.labels}>
        {data.map((d, i) => (
          <Text key={i} style={styles.label} numberOfLines={1}>
            {d.label}
          </Text>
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
  labels: {
    flexDirection: 'row',
    width: '100%',
    paddingHorizontal: 8,
  },
  label: {
    flex: 1,
    color: colors.textSecondary,
    fontSize: 10,
    textAlign: 'center',
  },
});
