import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { colors, typography } from '../../theme';

interface PulseGaugeProps {
  score: number;
  size?: number;
  label?: string;
}

/**
 * Relationship Pulse score gauge (0-100) drawn as a top-opening semicircle.
 */
export default function PulseGauge({ score, size = 220, label = 'Relationship Pulse' }: PulseGaugeProps) {
  const clamped = Math.max(0, Math.min(100, score));
  const color = clamped < 40 ? colors.danger : clamped < 70 ? colors.warning : colors.accent;

  const cx = size / 2;
  const cy = size / 2;
  const r = size / 2 - 8;

  const polar = (angleDeg: number) => {
    const rad = (angleDeg * Math.PI) / 180;
    return { x: cx + r * Math.cos(rad), y: cy - r * Math.sin(rad) };
  };

  const arc = (startAngle: number, endAngle: number) => {
    const s = polar(startAngle);
    const e = polar(endAngle);
    const large = Math.abs(endAngle - startAngle) > 180 ? 1 : 0;
    return `M ${s.x.toFixed(2)} ${s.y.toFixed(2)} A ${r} ${r} 0 ${large} 0 ${e.x.toFixed(2)} ${e.y.toFixed(2)}`;
  };

  const fraction = clamped / 100;

  return (
    <View style={styles.wrap}>
      <Svg width={size} height={size / 2}>
        <Path d={arc(180, 0)} stroke={colors.border} strokeWidth={14} strokeLinecap="round" fill="none" />
        <Path
          d={arc(180, 180 - 180 * fraction)}
          stroke={color}
          strokeWidth={14}
          strokeLinecap="round"
          fill="none"
        />
      </Svg>
      <Text style={[styles.score, { color }]}>{clamped}</Text>
      <Text style={styles.caption}>/ 100</Text>
      <Text style={styles.label}>{label}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    alignItems: 'center',
  },
  score: {
    fontSize: 44,
    fontWeight: '800',
    marginTop: -8,
    fontVariant: ['tabular-nums'],
  },
  caption: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: -6,
  },
  label: {
    color: colors.textSecondary,
    fontSize: typography.body,
    fontWeight: '600',
    marginTop: 6,
  },
});
