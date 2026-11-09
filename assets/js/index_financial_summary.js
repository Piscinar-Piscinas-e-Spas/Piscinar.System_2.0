(function () {
  // Esse script pega o payload renderizado pela home e monta a camada interativa
  // do resumo financeiro sem nova ida ao backend.
  const root = document.getElementById('financialSummaryApp');
  if (!root) {
    return;
  }

  const payload = JSON.parse(root.getAttribute('data-financial-payload') || '{}');
  const table = document.getElementById('financialHeatmapTable');
  const lowestContainer = document.getElementById('financialLowestMonths');
  const highestContainer = document.getElementById('financialHighestMonths');
  const currentMonthEl = document.getElementById('financialCurrentMonthTotal');
  const expectedEl = document.getElementById('financialExpectedValue');
  const indicatorBox = document.getElementById('financialIndicatorBox');
  const indicatorValue = document.getElementById('financialIndicatorValue');
  const sourceInputs = document.querySelectorAll('.financial-source-input');
  const sourceMultipliers = payload.sourceMultipliers || {
    vendas: 1,
    servicos: 1,
    compras: -1
  };
  const easterTargets = [
    document.getElementById('financialSummarySecret'),
    document.getElementById('financialCashButton')
  ];
  let chart;

  const formatCurrency = (value) => new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL'
  }).format(Number(value || 0));

  const isTypingTarget = (element) => {
    if (!element) {
      return false;
    }

    const tagName = (element.tagName || '').toLowerCase();
    return element.isContentEditable || ['input', 'textarea', 'select'].includes(tagName);
  };

  const toggleFinancialEasterEgg = () => {
    // O resumo detalhado fica escondido por padrão e pode ser revelado
    // por shortcut. Isso deixa a home mais limpa para uso rapido.
    root.classList.toggle('is-easter-visible');
  };

  const getSelectedSources = () => {
    // "vendas" e a base minima obrigatoria. As outras fontes entram como soma opcional.
    const selected = ['vendas'];
    sourceInputs.forEach((input) => {
      if (input.value !== 'vendas' && input.checked) {
        selected.push(input.value);
      }
    });
    return selected;
  };

  const buildAnalysis = (selectedSources) => {
    // Aqui o payload bruto vira uma matriz ano/mes com medias, totais
    // e candidatos de sazonalidade para promocao.
    const yearsSet = new Set();
    const matrix = {};
    const heatValues = [];
    const rows = [];
    const yearTotals = {};
    const promotionCandidates = [];

    selectedSources.forEach((sourceKey) => {
      const sourceRows = payload.seriesBySource[sourceKey] || {};
      const multiplier = Number(sourceMultipliers[sourceKey] || 1);
      Object.entries(sourceRows).forEach(([yearKey, monthMap]) => {
        const year = Number(yearKey);
        if (!Number.isFinite(year) || year <= 0 || year > payload.currentYear) {
          return;
        }

        yearsSet.add(year);
        matrix[year] = matrix[year] || {};

        Object.entries(monthMap || {}).forEach(([monthKey, amountValue]) => {
          const month = Number(monthKey);
          if (month < 1 || month > 12) {
            return;
          }

          matrix[year][month] = Number(matrix[year][month] || 0) + (Number(amountValue || 0) * multiplier);
        });
      });
    });

    const years = Array.from(yearsSet).sort((a, b) => b - a);
    years.forEach((year) => {
      yearTotals[year] = 0;
    });

    for (let month = 1; month <= 12; month += 1) {
      const cells = [];
      const historicalAverageBase = [];

      years.forEach((year) => {
        const rawValue = Number((matrix[year] || {})[month] || 0);
        const isFutureCell = year === payload.currentYear && month > payload.currentMonth;
        const displayValue = isFutureCell ? null : rawValue;

        if (displayValue !== null) {
          yearTotals[year] += displayValue;
          heatValues.push(displayValue);
        }

        cells.push({ year, value: displayValue });

        if (displayValue === null) {
          return;
        }

        if (year === payload.currentYear && month === payload.currentMonth) {
          return;
        }

        historicalAverageBase.push(rawValue);
      });

      const monthAverage = historicalAverageBase.length
        ? historicalAverageBase.reduce((sum, value) => sum + value, 0) / historicalAverageBase.length
        : 0;

      rows.push({
        month,
        monthLabel: payload.monthLabels[month - 1],
        cells,
        monthAverage
      });

      if (monthAverage !== 0) {
        promotionCandidates.push({
          month,
          label: payload.monthLabels[month - 1],
          average: monthAverage
        });
      }
    }

    promotionCandidates.sort((a, b) => a.average - b.average);

    const currentMonthAverage = Number((rows[payload.currentMonth - 1] || {}).monthAverage || 0);
    const expectedValue = payload.daysInMonth > 0
      ? (currentMonthAverage / payload.daysInMonth) * payload.currentDay
      : 0;

    return {
      years,
      rows,
      yearTotals,
      heatMin: heatValues.length ? Math.min(...heatValues) : 0,
      heatMax: heatValues.length ? Math.max(...heatValues) : 0,
      heatScaleValues: heatValues.slice().sort((a, b) => a - b),
      currentMonthTotal: Number((matrix[payload.currentYear] || {})[payload.currentMonth] || 0),
      expectedValue,
      chartValues: rows.map((row) => row.monthAverage),
      lowestMonths: promotionCandidates.slice(0, 3),
      highestMonths: promotionCandidates.slice().reverse().slice(0, 3)
    };
  };

  const getPercentileValue = (sortedValues, percentile) => {
    if (!sortedValues.length) {
      return 0;
    }

    const position = Math.max(0, Math.min(sortedValues.length - 1, (sortedValues.length - 1) * percentile));
    const lowerIndex = Math.floor(position);
    const upperIndex = Math.ceil(position);

    if (lowerIndex === upperIndex) {
      return sortedValues[lowerIndex];
    }

    const weight = position - lowerIndex;
    return sortedValues[lowerIndex] + ((sortedValues[upperIndex] - sortedValues[lowerIndex]) * weight);
  };

  const getActiveAppTheme = () => document.documentElement.getAttribute('data-app-theme') || 'light';

  const interpolateOklch = (from, to, ratio) => {
    const hueDelta = ((to.h - from.h + 540) % 360) - 180;

    return {
      l: from.l + ((to.l - from.l) * ratio),
      c: from.c + ((to.c - from.c) * ratio),
      h: (from.h + (hueDelta * ratio) + 360) % 360
    };
  };

  const formatOklch = (color) => `oklch(${color.l.toFixed(6)} ${color.c.toFixed(6)} ${color.h.toFixed(4)})`;

  const heatColorFromStops = (ratio, stops) => {
    if (stops.length === 1) {
      return formatOklch(stops[0]);
    }

    const clampedRatio = Math.max(0, Math.min(1, ratio));
    const scaledPosition = clampedRatio * (stops.length - 1);
    const startIndex = Math.min(stops.length - 2, Math.floor(scaledPosition));
    const endIndex = startIndex + 1;
    const localRatio = scaledPosition - startIndex;

    return formatOklch(interpolateOklch(stops[startIndex], stops[endIndex], localRatio));
  };

  const heatColorFromScale = (ratio, scale) => {
    if (Array.isArray(scale.stops)) {
      return heatColorFromStops(ratio, scale.stops);
    }

    return heatColorFromStops(ratio, [scale.min, scale.mid, scale.max]);
  };

  const getHeatScale = () => {
    if (getActiveAppTheme() === 'edgerunner-street') {
      return {
        min: { l: 0.68, c: 0.14, h: 230 },
        mid: { l: 0.72, c: 0.19, h: 335 },
        max: { l: 0.90, c: 0.18, h: 100 }
      };
    }

    if (getActiveAppTheme() === 'wellbeing') {
      return {
        stops: [
          { l: 0.92, c: 0.02, h: 160 },
          { l: 0.85, c: 0.05, h: 165 },
          { l: 0.75, c: 0.09, h: 170 },
          { l: 0.62, c: 0.13, h: 175 }
        ]
      };
    }

    return {
      min: { l: 0.66357, c: 0.22314, h: 25.7269 },
      mid: { l: 0.792688, c: 0.171026, h: 70.6699 },
      max: { l: 0.700369, c: 0.191106, h: 143.1959 }
    };
  };

  const getHeatTextScale = () => {
    if (getActiveAppTheme() !== 'edgerunner-street') {
      return null;
    }

    return {
      fixed: { l: 0.1317, c: 0.0659, h: 312.07 }
    };
  };

  const heatStyle = (value, min, max, scaleValues = []) => {
    // A cor do heatmap segue a escala do tema conforme o valor relativo
    // daquele mes dentro da serie carregada.
    if (value === null || value === undefined) {
      return { backgroundColor: '', color: '' };
    }

    let localMin = min;
    let localMax = max;

    if (scaleValues.length >= 5) {
      localMin = getPercentileValue(scaleValues, 0.1);
      localMax = getPercentileValue(scaleValues, 0.9);
    }

    if (localMax <= localMin) {
      localMin = min;
      localMax = max;
    }

    const heatScale = getHeatScale();
    const textScale = getHeatTextScale();

    if (localMax <= localMin) {
      return {
        backgroundColor: heatColorFromScale(0.5, heatScale),
        color: textScale ? formatOklch(textScale.fixed) : ''
      };
    }

    const ratio = Math.max(0, Math.min(1, (value - localMin) / (localMax - localMin)));
    return {
      backgroundColor: heatColorFromScale(ratio, heatScale),
      color: textScale ? formatOklch(textScale.fixed) : ''
    };
  };

  const renderPromotions = (container, months, className) => {
    // Reaproveita a mesma renderizacao para meses fracos e fortes.
    container.innerHTML = '';

    if (!months.length) {
      const empty = document.createElement('div');
      empty.className = 'text-muted small';
      empty.textContent = 'Sem historico suficiente.';
      container.appendChild(empty);
      return;
    }

    months.forEach((month) => {
      const item = document.createElement('div');
      item.className = `promotion-pill ${className}`;
      item.textContent = month.label;
      container.appendChild(item);
    });
  };

  const renderTable = (analysis) => {
    // Reconstroi a tabela inteira sempre que o usuario muda as fontes selecionadas.
    const thead = table.querySelector('thead tr');
    const tbody = table.querySelector('tbody');
    const tfoot = table.querySelector('tfoot tr');

    thead.innerHTML = '<th>Meses</th>';
    analysis.years.forEach((year) => {
      const th = document.createElement('th');
      th.textContent = year;
      thead.appendChild(th);
    });
    const averageTh = document.createElement('th');
    averageTh.textContent = 'Media Mes/Ano';
    thead.appendChild(averageTh);

    tbody.innerHTML = '';
    analysis.rows.forEach((row) => {
      const tr = document.createElement('tr');
      const monthTh = document.createElement('th');
      monthTh.textContent = row.monthLabel;
      tr.appendChild(monthTh);

      row.cells.forEach((cell) => {
        const td = document.createElement('td');
        if (cell.value === null) {
          td.innerHTML = '&nbsp;';
        } else {
          td.textContent = formatCurrency(cell.value);
          const cellStyle = heatStyle(cell.value, analysis.heatMin, analysis.heatMax, analysis.heatScaleValues);
          td.style.backgroundColor = cellStyle.backgroundColor;
          td.style.color = cellStyle.color;
        }
        tr.appendChild(td);
      });

      const avgTd = document.createElement('td');
      avgTd.className = 'financial-average-cell';
      avgTd.textContent = formatCurrency(row.monthAverage);
      tr.appendChild(avgTd);
      tbody.appendChild(tr);
    });

    tfoot.innerHTML = '<th>Total Ano</th>';
    analysis.years.forEach((year) => {
      const td = document.createElement('td');
      td.textContent = formatCurrency(analysis.yearTotals[year] || 0);
      tfoot.appendChild(td);
    });
    const tail = document.createElement('td');
    tail.innerHTML = '&nbsp;';
    tfoot.appendChild(tail);
  };

  const renderChart = (analysis) => {
    // O grafico mistura barra e linha para mostrar media mensal e tendencia no mesmo canvas.
    const canvas = document.getElementById('financialAverageChart');
    if (!canvas || typeof Chart === 'undefined') {
      return;
    }

    if (chart) {
      chart.destroy();
    }

    chart = new Chart(canvas.getContext('2d'), {
      type: 'bar',
      data: {
        labels: payload.monthShortLabels,
        datasets: [
          {
            type: 'bar',
            label: 'Media Mes/Ano',
            data: analysis.chartValues,
            backgroundColor: '#86a8d8',
            borderRadius: 8
          },
          {
            type: 'line',
            label: 'Tendencia',
            data: analysis.chartValues,
            borderColor: '#f4cf3a',
            backgroundColor: '#f4cf3a',
            borderWidth: 2,
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 4
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: (context) => `${context.dataset.label}: ${formatCurrency(context.parsed.y || 0)}`
            }
          }
        },
        scales: {
          y: {
            ticks: {
              callback: (value) => formatCurrency(value)
            }
          }
        }
      }
    });
  };

  const renderAnalysis = () => {
    // Ponto central de refresh da UI: recalcula analise e redistribui tudo na tela.
    const analysis = buildAnalysis(getSelectedSources());
    const indicator = analysis.currentMonthTotal - analysis.expectedValue;

    renderTable(analysis);
    renderChart(analysis);
    renderPromotions(lowestContainer, analysis.lowestMonths, 'promotion-pill-low');
    renderPromotions(highestContainer, analysis.highestMonths, 'promotion-pill-high');

    currentMonthEl.textContent = formatCurrency(analysis.currentMonthTotal);
    expectedEl.textContent = formatCurrency(analysis.expectedValue);
    indicatorValue.textContent = formatCurrency(indicator);
    indicatorBox.classList.remove('financial-indicator-positive', 'financial-indicator-negative', 'financial-indicator-neutral');
    indicatorBox.classList.add(indicator > 0 ? 'financial-indicator-positive' : (indicator < 0 ? 'financial-indicator-negative' : 'financial-indicator-neutral'));
  };

  sourceInputs.forEach((input) => {
    input.addEventListener('change', renderAnalysis);
  });

  window.addEventListener('app-theme-change', renderAnalysis);

  if (easterTargets.every(Boolean)) {
    // Shortcut escondido para liberar a versão detalhada do painel financeiro.
    document.addEventListener('keydown', (event) => {
      if (event.repeat || isTypingTarget(event.target)) {
        return;
      }

      const key = String(event.key || '').toLowerCase();
      if (!event.ctrlKey || !event.altKey || !event.shiftKey || key !== 'f') {
        return;
      }

      event.preventDefault();
      toggleFinancialEasterEgg();
    });
  }

  // Primeira pintura da interface ja acontece com o payload embutido na pagina.
  renderAnalysis();
})();
