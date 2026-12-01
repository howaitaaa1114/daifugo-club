(() => {
  const select = document.getElementById('history-period');
  const message = document.getElementById('history-message');
  const charts = [
    { id: 'chart-cpu', key: 'cpu', color: '#70d6bb' },
    { id: 'chart-memory', key: 'memory', color: '#80b9ff' },
    { id: 'chart-disk', key: 'disk', color: '#ffc879' },
  ];
  let current = null;
  let sequence = 0;
  let timer = null;
  let stopped = false;
  const timeLabel = (seconds, period) => new Intl.DateTimeFormat('ja-JP', {
    timeZone: 'Asia/Tokyo', ...(period === '7d' ? { month: 'numeric', day: 'numeric' } : { hour: '2-digit', minute: '2-digit' }),
  }).format(new Date(seconds * 1000));

  function draw(chart, data) {
    const canvas = document.getElementById(chart.id);
    const width = Math.max(1, canvas.clientWidth), height = Math.max(1, canvas.clientHeight);
    const scale = window.devicePixelRatio || 1;
    canvas.width = Math.round(width * scale); canvas.height = Math.round(height * scale);
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);
    const left = 35, right = width - 8, top = 8, bottom = height - 26;
    const plotWidth = Math.max(1, right - left), plotHeight = Math.max(1, bottom - top);
    ctx.font = '11px system-ui, sans-serif'; ctx.fillStyle = '#afc0c7'; ctx.strokeStyle = '#354a56'; ctx.lineWidth = 1;
    for (const value of [0, 50, 100]) {
      const y = bottom - value / 100 * plotHeight;
      ctx.beginPath(); ctx.moveTo(left, y); ctx.lineTo(right, y); ctx.stroke();
      ctx.textAlign = 'right'; ctx.fillText(`${value}%`, left - 5, y + 4);
    }
    if (!data) return;
    ctx.textAlign = 'left'; ctx.fillText(timeLabel(data.start, data.period), left, height - 5);
    ctx.textAlign = 'right'; ctx.fillText(timeLabel(data.end, data.period), right, height - 5);
    const xFor = time => left + (time - data.start) / (data.end - data.start) * plotWidth;
    let previous = null;
    ctx.strokeStyle = chart.color; ctx.fillStyle = chart.color; ctx.lineWidth = 2;
    for (const point of data.points) {
      const value = point[chart.key];
      if (!Number.isFinite(value) || value < 0 || value > 100) { previous = null; continue; }
      const x = Math.max(left, Math.min(right, xFor(point.time))), y = bottom - value / 100 * plotHeight;
      if (previous && point.time - previous.time <= data.bucket_seconds) {
        ctx.beginPath(); ctx.moveTo(previous.x, previous.y); ctx.lineTo(x, y); ctx.stroke();
      }
      ctx.beginPath(); ctx.arc(x, y, 2, 0, Math.PI * 2); ctx.fill();
      previous = { x, y, time: point.time };
    }
  }

  function redraw() { for (const chart of charts) draw(chart, current); }
  async function loadHistory(showLoading = true) {
    clearTimeout(timer);
    const request = ++sequence;
    if (showLoading) { current = null; redraw(); message.textContent = '履歴を読み込んでいます。'; }
    try {
      const response = await fetch(`/api/history.php?period=${encodeURIComponent(select.value)}`, { credentials: 'same-origin', cache: 'no-store' });
      if (request !== sequence) return;
      if (response.status === 401) { stopped = true; throw new Error('セッションが終了しました。ログインし直してください。'); }
      if (!response.ok) throw new Error('履歴を取得できません。MySQLの状態を確認してください。');
      const data = await response.json();
      if (request !== sequence) return;
      current = data; redraw();
      message.textContent = data.points.length ? `集計間隔：${data.bucket_seconds}秒。記録がない時間は線をつなぎません。` : 'この期間の監視データはありません。';
    } catch (error) {
      if (request === sequence) message.textContent = error.message || '履歴を取得できません。';
    } finally {
      if (request === sequence && !stopped) timer = setTimeout(() => loadHistory(false), 30000);
    }
  }
  select.addEventListener('change', () => loadHistory());
  window.addEventListener('resize', redraw);
  loadHistory();
})();
