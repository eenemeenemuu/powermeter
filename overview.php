<?php

require('config.inc.php');
require('functions.inc.php');

list($files, $pos, $file_dates) = pm_scan_log_file_dir();

echo '<html><head><link rel="icon" type="image/png" href="favicon.png" /><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"><meta name="viewport" content="width=device-width" />';

if (isset($_GET['update'])) {
    foreach (explode("\n", file_get_contents($log_file_dir.'chart_stats.csv')) as $line) {
        $stat_parts = explode(',', $line);
        if ($stat_parts[0]) {
            $chart_stats_file_content[] = $stat_parts[0];
        }
    }
    foreach (explode("\n", file_get_contents($log_file_dir.'chart_details_'.$power_details_resolution.'.csv')) as $line) {
        $stat_parts = explode(',', $line);
        if ($stat_parts[0]) {
            $chart_details_file_content[] = $stat_parts[0];
        }
    }
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off' ? 'https' : 'http';
    for ($i = count($files); $i > 0; $i--) {
        if (($_GET['update'] == 'all' && $_GET['key'] == $host_auth_key) || ($_GET['update'] == 'missing' && (!in_array($files[$i]['date'], $chart_stats_file_content) || ($power_details_resolution && !in_array($files[$i]['date'], $chart_details_file_content))))) {
            file_get_contents($protocol.'://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['PHP_SELF']).'/chart.php?file='.$files[$i]['date']);
        }
    }
}

list($chart_stats, $chart_stats_month, $chart_stats_month_feed) = pm_scan_chart_stats();
if ($chart_stats_month) {
    krsort($chart_stats_month);
}
if ($chart_stats_month_feed) {
    krsort($chart_stats_month_feed);
}

$feed_measured = false;
$min_max_measured = false;
foreach ($chart_stats as $data) {
    if (isset($data[8])) {
        $feed_measured = true;
        $min_max_measured = true;
        break;
    } elseif (isset($data[7])) {
        $min_max_measured = true;
    } elseif (isset($data[6])) {
        $feed_measured = true;
    }
}

$power_details_max_count = 0;
if ($power_details_resolution) {
    foreach (explode("\n", file_get_contents($log_file_dir.'chart_details_'.$power_details_resolution.'.csv')) as $line) {
        $stat_parts = explode(',', $line);
        if ($stat_parts[0]) {
            $power_details_wh[$stat_parts[0]] = unserialize(substr($line, strpos($line, ',') + 1));
            list($power_details_wh2[$stat_parts[0]], $power_details_wh3[$stat_parts[0]]) = pm_calculate_power_details($power_details_wh[$stat_parts[0]]);
            $power_details_max_count = max(count($power_details_wh[$stat_parts[0]]), $power_details_max_count);
        }
    }
}

echo '<link rel="stylesheet" href="css/tablesort.css"><script src="js/tablesort.min.js"></script><script src="js/tablesort.number.min.js"></script>';
echo '<title>'.$unit1_label.'sübersicht</title><style>table, th, td { border: 1px solid black; border-collapse: collapse; padding: 3px; } td.v { text-align: right; } th { position: sticky; top: 0; background-color: white; background-clip: padding-box; box-shadow: 0 2px 2px -1px rgba(0, 0, 0, 0.5); } </style></head><body>🔌 <a href=".">Zur aktuellen Leistungsanzeige</a><br /><br />';

pm_print_monthly_overview($feed_measured ? $unit1_label_in : $unit1_label, $chart_stats_month);
if ($feed_measured) {
    pm_print_monthly_overview($unit1_label_out, $chart_stats_month_feed, true);
}

echo '<table border="1" id="daily" class="sort"><thead><tr><th data-sort-default>Datum</th><th>'.($feed_measured ? $unit1_label_in : $unit1_label).'<br />('.$unit1.'h)</th><th>von</th><th>bis</th><th>Peak<br />('.$unit1.')</th><th>um</th>';
if ($feed_measured) {
    echo '<th>'.$unit1_label_out.'<br />('.$unit1.'h)</th>';
}
if ($min_max_measured) {
    echo '<th>'.$unit2.'<br />(min)</th>';
    echo '<th>'.$unit2.'<br />(max)</th>';
}
for ($i = 0; $i < $power_details_max_count; $i++) {
    echo '<th>&lt;&nbsp;'.($i+1) * $power_details_resolution.'&nbsp;'.$unit1.'<br />('.$unit1.'h)</th>';
}
echo '</tr></thead><tbody>';

$file_dates_w_stats_data = array_unique(array_merge($file_dates, array_keys($chart_stats)));
rsort($file_dates_w_stats_data);
foreach ($file_dates_w_stats_data as $date) {
    echo "<tr><td>".(in_array($date, $file_dates) ? "<a href=\"chart.php?file={$date}\">{$date}</a>" : $date)."</td><td class=\"v\">{$chart_stats[$date][1]}</td><td>{$chart_stats[$date][2]}</td><td>{$chart_stats[$date][3]}</td><td class=\"v\">{$chart_stats[$date][4]}</td><td>{$chart_stats[$date][5]}</td>";
    if ($feed_measured) {
        if (!isset($chart_stats[$date])) {
            $this_feed_data = '';
        } else {
            $this_feed_data = isset($chart_stats[$date][6]) ? $chart_stats[$date][6] : 0;
            if ($min_max_measured && !isset($chart_stats[$date][8])) {
                $this_feed_data = 0;
            }
        }
        echo '<td class="v">'.$this_feed_data.'</td>';
    }
    if ($min_max_measured) {
        $index_min = isset($chart_stats[$date][8]) ? 7 : 6;
        $index_max = isset($chart_stats[$date][8]) ? 8 : 7;
        echo '<td class="v">'.(isset($chart_stats[$date][$index_min]) ? $chart_stats[$date][$index_min] : '').'</td>';
        echo '<td class="v">'.(isset($chart_stats[$date][$index_max]) ? $chart_stats[$date][$index_max] : '').'</td>';
    }
    for ($i = 0; $i < $power_details_max_count; $i++) {
        echo '<td class="v">'.($power_details_wh3[$date][$i * $power_details_resolution] ? pm_round($power_details_wh3[$date][$i * $power_details_resolution], true) : '').'</td>';
    }
    echo '</tr>';
}
echo '</tbody></table><script>new Tablesort(document.getElementById(\'daily\'), { descending: true });</script></body></html>';

//EOF
