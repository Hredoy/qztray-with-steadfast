import { Ionicons } from '@expo/vector-icons';
import React, { useEffect, useMemo, useState } from 'react';
import { Animated, AppState, Easing, StyleSheet, useWindowDimensions, View } from 'react-native';
import { useApp } from '../app';
import { useReduceMotion } from './Blocks';

const PARTICLES = 18;

function Particle({ i, width, height }: { i: number; width: number; height: number }) {
  const { colors } = useApp();
  const fall = useMemo(() => new Animated.Value(0), []);
  const heart = i % 4 === 0;
  // Spread without random numbers, so nothing jumps on a re-render.
  const left = ((i * 97) % 100) / 100 * width;
  const size = heart ? 14 + (i % 3) * 6 : 4 + (i % 3) * 2;

  useEffect(() => {
    const duration = 9000 + (i % 5) * 2200;
    fall.setValue((i % PARTICLES) / PARTICLES);
    const first = Animated.timing(fall, { toValue: 1, duration: duration * (1 - (i % PARTICLES) / PARTICLES), easing: Easing.linear, useNativeDriver: true });
    const loop = Animated.loop(Animated.timing(fall, { toValue: 1, duration, easing: Easing.linear, useNativeDriver: true }));
    let running: Animated.CompositeAnimation = first;
    first.start(({ finished }) => {
      if (!finished) return;
      fall.setValue(0);
      running = loop;
      loop.start();
    });
    return () => running.stop();
  }, []);

  return (
    <Animated.View style={{ position: 'absolute', left, opacity: heart ? 0.2 : 0.6, transform: [{ translateY: fall.interpolate({ inputRange: [0, 1], outputRange: [-30, height + 30] }) }] }}>
      {heart
        ? <Ionicons name="heart" size={size} color={colors.primary} />
        : <View style={{ width: size, height: size, borderRadius: size, backgroundColor: colors.dark ? '#ffffff' : '#8fb8e8' }} />}
    </Animated.View>
  );
}

/** Snow and hearts behind the content. Never takes touches; off with "Remove animations" and in the background. */
export default function Effects() {
  const { width, height } = useWindowDimensions();
  const reduce = useReduceMotion();
  const [active, setActive] = useState(true);
  useEffect(() => {
    const sub = AppState.addEventListener('change', (s) => setActive(s === 'active'));
    return () => sub.remove();
  }, []);
  if (reduce || !active) return null;
  return (
    <View pointerEvents="none" style={StyleSheet.absoluteFill} importantForAccessibility="no-hide-descendants">
      {Array.from({ length: PARTICLES }, (_, i) => <Particle key={i} i={i} width={width} height={height} />)}
    </View>
  );
}
