/** The order screen's stepper: the steps to draw and the last one reached. "Arrived" is a pre-order step only. */
export function progress(order: { type: string; status: string; stage: string | null }) {
  const preorder = order.type === 'preorder';
  const steps = ['placed', 'confirmed', ...(preorder ? ['arrived'] : []), 'shipped', 'delivered'];
  const reached = order.stage === 'delivered' || order.stage === 'shipped' ? order.stage
    : order.stage === 'ready' && preorder ? 'arrived'
      : order.status === 'approved' ? 'confirmed' : 'placed';
  return { steps, done: steps.indexOf(reached) };
}
