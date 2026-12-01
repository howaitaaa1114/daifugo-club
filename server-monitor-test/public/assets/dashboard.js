(() => {
  const status = document.getElementById('refresh-status');
  const metricAlert = document.getElementById('metric-alert');
  const serviceAlert = document.getElementById('service-alert');
  const labels = { running: '稼働中', stopped: '停止中', unknown: '状態を確認中', error: '取得失敗' };
  const setAlert = (element, text) => { element.textContent = text; element.hidden = !text; };
  const bytes = value => {
    if (value === null || value === undefined || !Number.isFinite(Number(value)) || Number(value) < 0) return '取得不可';
    let n = Number(value), index = 0;
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    while (n >= 1024 && index < units.length - 1) { n /= 1024; index++; }
    return `${index ? n.toFixed(1) : Math.round(n)} ${units[index]}`;
  };
  const timestamp = (value, database = false) => {
    if (!value) return '未取得';
    const date = new Date(database ? value.replace(' ', 'T') + 'Z' : value);
    if (Number.isNaN(date.getTime())) return '取得不可';
    return new Intl.DateTimeFormat('ja-JP', { timeZone: 'Asia/Tokyo', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).format(date) + '（日本時間）';
  };
  function render(data) {
    const metrics = data.metrics;
    setAlert(metricAlert, data.database_error ? 'データベースに接続できません。監視データを取得できない状態です。' : !metrics ? '監視データがありません。収集スクリプトの実行後に確認してください。' : data.metrics_stale ? '監視データが古くなっています。収集処理を確認してください。' : '');
    for (const key of ['cpu', 'memory', 'disk']) {
      const card = document.querySelector(`[data-metric="${key}"]`);
      const raw = metrics?.[`${key}_percent`];
      const value = raw === null || raw === undefined || raw === '' ? NaN : Number(raw);
      const level = !Number.isFinite(value) || value < 0 || value > 100 ? 'unknown' : value >= Number(data.critical) ? 'critical' : value >= Number(data.warning) ? 'warning' : 'normal';
      card.className = `metric-card ${level}`;
      card.querySelector('.metric-value').textContent = level === 'unknown' ? '取得不可' : `${value.toFixed(1)}%`;
      const progress = card.querySelector('progress'), label = card.querySelector('.metric-label');
      progress.hidden = label.hidden = level === 'unknown';
      if (level !== 'unknown') {
        progress.value = value;
        label.textContent = level === 'critical' ? '危険：使用率が高くなっています' : level === 'warning' ? '注意：使用率が高くなっています' : '通常';
      }
    }
    for (const element of document.querySelectorAll('[data-field]')) element.textContent = bytes(metrics?.[element.dataset.field]);
    document.getElementById('disk-mount').textContent = metrics?.disk_mount || '未取得';
    document.getElementById('metric-time').textContent = timestamp(metrics?.sampled_at, true);
    setAlert(serviceAlert, data.services_stale ? 'サービス状態が未取得か古くなっています。' : '');
    for (const key of ['apache', 'mysql']) {
      const element = document.querySelector(`[data-service="${key}"]`);
      const reported = data.services?.services?.[key]?.status;
      const value = Object.hasOwn(labels, reported) ? reported : 'error';
      element.className = `service-status ${value}`; element.textContent = labels[value];
    }
    document.getElementById('service-time').textContent = timestamp(data.services?.sampled_at);
  }
  let stopped = false;
  async function refresh() {
    if (stopped) return;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const response = await fetch('/api/metrics.php', { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      if (response.status === 401) { stopped = true; setAlert(status, 'セッションが終了しました。ログインし直してください。'); return; }
      if (!response.ok) throw new Error('更新に失敗しました。表示は以前のデータの可能性があります。');
      render(await response.json());
      setAlert(status, '');
    } catch (error) {
      setAlert(status, '更新に失敗しました。表示は以前のデータの可能性があります。');
    } finally {
      clearTimeout(timeout);
      if (!stopped) setTimeout(refresh, 5000);
    }
  }
  refresh();
})();
