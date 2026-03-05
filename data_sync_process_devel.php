<?php


function get_dataset_header() {
    return [
        "id",
        "created",
        "uploader",
        "latestSnapshot",
        "name",
        "publishDate",
        "onBrainlife",
        "sessionsNum",
        "file_size",
        "byte_size_format",
        "totalFiles",
        "participants",
        "age_min",
        "age_max",
        "BIDSVersion",
        "License",
        "Authors",
        "Acknowledgements",
        "HowToAcknowledge",
        "Funding",
        "ReferencesAndLinks",
        "DatasetDOI",
        "EthicsApprovals",
        "tasks",
        "HEDVersion",
        "modalities",
        "readme",
        "local_dataset",
        "processed",
        "hedAnnotation"
    ];
}

function get_supplementary_dataset_header() {
    return [
        "id",
        "latestSnapshot_created",
        "description_name",
        "primaryModality",
        "secondaryModalities",
        "issues",
        "git_local_tag",
        "git_remote_tag"
    ];
}

/**
 * @param string $method  HTTP method (GET, POST, PUT, DELETE)
 * @param string $url     API endpoint URL
 * @param array  $data    Request payload
 * @param bool   $fatal   If true, exit on non-200 response; if false, return null
 * @return array|null      Decoded JSON response, or null on error when $fatal is false
 */
function CallAPI($method, $url, $data, $fatal = true)
{
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($httpCode != 200) {
        $error_status = match ($httpCode) {
            404 => "404: API Not found",
            500 => "500: servers replied with an error.",
            502 => "502: servers may be down or being upgraded.",
            503 => "503: service unavailable.",
            default => "Undocumented error: $httpCode : $curlError",
        };
        fwrite(STDERR, $error_status . PHP_EOL);
        if ($fatal) {
            exit(1);
        }
        return null;
    }

    return json_decode($response, true);
}

function generate_access_token()
{
    $credential_path = __DIR__ . '/nemar-credentials.json';
    if (!file_exists($credential_path) || !is_file($credential_path) || !is_readable($credential_path)) {
        fwrite(STDERR, "$credential_path is missing or not readable.\n");
        exit(1);
    }

    $credentials = file_get_contents($credential_path);
    $creds_data  = json_decode($credentials, true);
    if (!is_array($creds_data)) {
        fwrite(STDERR, "Failed to parse JSON in $credential_path\n");
        exit(1);
    }

    $json_creds = [];

    foreach ($creds_data as $cred) {
        $username = $cred['username'] ?? '';
        $password = $cred['password'] ?? '';
        $api_url  = rtrim($cred['api_url'], '/');
        $post_data = ['username' => $username, 'password' => $password];

        $result = CallAPI("POST", $api_url . '/token', $post_data);
        if (!is_array($result)) {
            fwrite(STDERR, "Token endpoint did not return an array for {$cred['type']}.\n");
            exit(1);
        }

        // Figure out which key the API used for the token
        if (isset($result['access_token'])) {
            $token_key = 'access_token';
        } elseif (isset($result['nemar_access_token'])) {
            $token_key = 'nemar_access_token';
        } else {
            fwrite(STDERR, "No access token found in response for {$cred['api_url']}.\n");
            exit(1);
        }

        $access_token = $result[$token_key];

        $json_creds[] = [
            'type'             => $cred['type'],
            'api_url'          => $cred['api_url'],
            $token_key    => $access_token
        ];
    }

    if (empty($json_creds)) {
        fwrite(STDERR, "No tokens generated.\n");
        exit(1);
    }

    $token_path = __DIR__ . '/nemar-tokens.json';
    if (false === file_put_contents(
            $token_path,
            json_encode($json_creds, JSON_PRETTY_PRINT)
        )) {
        fwrite(STDERR, "Failed to write tokens to $token_path\n");
        exit(1);
    }
}

function get_access_token()
{
    $token_path = __DIR__ . '/nemar-tokens.json';
    if (!file_exists($token_path) || !is_file($token_path) || !is_readable($token_path)) {
        fwrite(STDERR, "$token_path is missing or not readable.\nPlease generate the access token.\n");
        exit(1);
    }

    $json = file_get_contents($token_path);
    $creds = json_decode($json, true);
    if (!is_array($creds)) {
        fwrite(STDERR, "Failed to parse JSON in $token_path\n");
        exit(1);
    }

    $tokens = [];
    foreach ($creds as $cred) {
        $type    = $cred['type']    ?? '(unknown)';
        $api_url = $cred['api_url'] ?? '';

        // Pick the right token field
        if (isset($cred['access_token'])) {
            $access_token = $cred['access_token'];
            $access_token_key = 'access_token';
        } elseif (isset($cred['nemar_access_token'])) {
            $access_token = $cred['nemar_access_token'];
            $access_token_key = 'nemar_access_token';
        } else {
            fwrite(STDERR, "No access token found for type \"{$type}\" at URL \"{$api_url}\".\n");
            exit(1);
        }

        $tokens[] = [
            'type'         => $type,
            'api_url'      => $api_url,
            'key_name'     => $access_token_key,
            'access_token' => $access_token,
        ];
    }

    return $tokens;
}

function save_to_csv_file($file_path, $header, $data)
{
    $fp = fopen($file_path, 'wb');
    fputcsv($fp, $header, ',');
    foreach ($data as $line) {
        fputcsv($fp, $line, ',');
    }
    fclose($fp);
}

function shellExecute($commandString, $workingDirPath, &$stdout="", &$stderr="")
{
    $descriptorspec = array(
        0 => array("pipe", "r"),  // stdin is a pipe that the child will read from
        1 => array("pipe", "w"),  // stdout is a pipe that the child will write to
        2 => array("pipe", "w")   // stderr is a pipe that the child will write to
    );

    $proc = proc_open(
        $commandString,
        $descriptorspec,
        $pipes,
        $workingDirPath
    );

    if (!is_resource($proc)) {
        throw new Exception("Cannot execute '$commandString' in '{$workingDirPath}'.");
    }

    // STDIN
    fclose($pipes[0]);

    // STDOUT
    while (!feof($pipes[1])) {
        $stdout .= fgets($pipes[1], 1024);
    }
    fclose($pipes[1]);

    // STDERR
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    return proc_close($proc);
}

/**
 * @throws Exception
 */
function get_tag($dir)
{
    $commandString = 'git tag | tail -1';
    $stdout = '';
    $stderr = '';
    $version = '';

    $returnCode = shellExecute($commandString, $dir, $stdout, $stderr);
    if ($returnCode != 0) {
        fwrite(STDERR, "git tag failed: " . trim($stderr) . PHP_EOL);
    } else {
        $version = trim($stdout);
    }
    return $version;
}

/**
 * @throws Exception
 */
function get_remote_tag($dir, $dataset_id)
{
    $openneuro_git_url = 'https://github.com/OpenNeuroDatasets/' . $dataset_id . '.git';
    $commandString = 'git ls-remote --tags ' . $openneuro_git_url . ' | tail -1 | sed "s/.*\///"';
    $stdout = '';
    $stderr = '';
    $version = '';

    $returnCode = shellExecute($commandString, $dir, $stdout, $stderr);
    if ($returnCode != 0) {
        fwrite(STDERR, "git remote tag failed: " . trim($stderr) . PHP_EOL);
    } else {
        $version = trim($stdout);
    }
    return $version;
}

function getHEDdata($dir_path) {
    $HEDVersion = '';
    $HEDAnnotation = 0;

    $targeted_file = $dir_path . '/dataset_description.json';
    if (file_exists($targeted_file)) {
        $j_data = json_decode(file_get_contents($targeted_file), TRUE);
        if (isset($j_data['HEDVersion'])) {
            $HEDVersion = $j_data['HEDVersion'];
            if (!empty($HEDVersion)) {
                // Find events.json files via git and check for "HED" key
                $stdout = '';
                $stderr = '';
                $commandString = 'git ls-tree -r HEAD | grep -E "events\\.json"';
                $returnCode = shellExecute($commandString, $dir_path, $stdout, $stderr);
                if ($returnCode == 0 && !empty(trim($stdout))) {
                    foreach (preg_split("/\r\n|\n|\r/", trim($stdout)) as $line) {
                        $parts = explode(' ', $line);
                        $sha = preg_split('/\t/', $parts[2]);
                        $stdout_1 = '';
                        $stderr_1 = '';
                        $returnCode = shellExecute('git show ' . $sha[0], $dir_path, $stdout_1, $stderr_1);
                        if ($returnCode != 0) {
                            continue;
                        }
                        $json = json_decode(trim($stdout_1), true);
                        if (is_array($json) && json_has_key_recursive($json, 'HED')) {
                            $HEDAnnotation = 1;
                            break;
                        }
                    }
                }
            }
        }
    }

    return array($HEDAnnotation, $HEDVersion);
}

function json_has_key_recursive(array $data, string $key): bool {
    if (array_key_exists($key, $data)) {
        return true;
    }
    foreach ($data as $value) {
        if (is_array($value) && json_has_key_recursive($value, $key)) {
            return true;
        }
    }
    return false;
}

function parse_extensions($stdout)
{
    $except_exts = ['.tsv', '.json', '.gz', '.csv', '.txt', '.dat'];
    $exts = [];
    foreach (preg_split("/\r\n|\n|\r/", trim($stdout)) as $ext) {
        if (!empty($ext) && !in_array($ext, $except_exts)) {
            $exts[] = $ext;
        }
    }
    return $exts;
}

/**
 * @throws Exception
 */
function get_file_formats($dir)
{
    // File extensions from files
    $commandString = 'git ls-tree -r --name-only HEAD | grep -E "^sub-" | grep -oEi "\\.([A-z0-9])+$" | sort -su';
    $stdout = '';
    $stderr = '';
    $exts = [];

    $returnCode = shellExecute($commandString, $dir, $stdout, $stderr);
    if ($returnCode != 0) {
        fwrite(STDERR, "File format detection failed: " . trim($stderr) . PHP_EOL);
    } else {
        $exts = parse_extensions($stdout);
    }

    // File extensions from directories
    $commandString = 'git ls-tree -rt HEAD | awk \'{if ($2 == "tree") print $4;}\' | grep -E "^sub-" | grep -oEi "\\.([A-z0-9])+$" | sort -su';
    $stdout = '';
    $stderr = '';

    $returnCode = shellExecute($commandString, $dir, $stdout, $stderr);
    if ($returnCode != 0) {
        fwrite(STDERR, "Directory format detection failed: " . trim($stderr) . PHP_EOL);
    } else {
        $dirExts = parse_extensions($stdout);
        if (!empty($dirExts)) {
            $exts = array_unique(array_merge($exts, $dirExts));
        }
    }

    return $exts;
}

/**
 * @throws Exception
 */
function get_runs_count($dir)
{
    $commandString = 'git ls-tree -r --name-only HEAD | grep -oEi  "run.*\\_" | grep -v "/" | sort -su';
    $stdout_2 = '';
    $stderr_2 = '';
    $runs = array();

    $returnCode = shellExecute($commandString, $dir, $stdout_2, $stderr_2);
    if ($returnCode != 0) {
        fwrite(STDERR, "Run count detection failed: " . trim($stderr_2) . PHP_EOL);
    } else {
        $result = trim($stdout_2);
        if (!empty($result)) {
            $runs = preg_split("/\r\n|\n|\r/", $result);
        }
    }
    return count($runs);
}

/**
 * @throws Exception
 */
function get_events_count($dir)
{
    $commandString = 'git ls-tree -r --name-only HEAD | grep -E  "^sub-.*events\\.tsv" | sort -su | wc -l';
    $stdout_2 = '';
    $stderr_2 = '';
    $count_event_files = 0;

    $returnCode = shellExecute($commandString, $dir, $stdout_2, $stderr_2);
    if ($returnCode != 0) {
        fwrite(STDERR, "Event count detection failed: " . trim($stderr_2) . PHP_EOL);
    } else {
        $count_event_files = trim($stdout_2);
    }
    return intval($count_event_files);
}

function get_channel_count_new($dir, $tsv_file=false) {
    $channel_counts = array();
    $channel_values = array();
    $dir_name = basename($dir);

    $stdout = '';
    $stderr = '';
    $commandString = 'git ls-tree -r HEAD | grep -v "derivatives" | grep -E "eeg.json|meg.json|channels.json|channels.tsv"';
    $returnCode = shellExecute($commandString, $dir, $stdout, $stderr);
    if ($returnCode != 0) {
        fwrite(STDERR, "Channel metadata lookup failed: " . trim($stderr) . PHP_EOL);
    } else {
        $result = trim($stdout);
        $splittedlines = preg_split("/\r\n|\n|\r/", $result);
        $json_file_list = [];
        $tsv_file_list = [];
        foreach ($splittedlines as $key => $line) {
            if (strpos($line, ".json") !== false) {
                $json_file_list[] = $line;
            } else {
                $tsv_file_list[] = $line;
            }
        }

        if (!empty($json_file_list)) {
            foreach ($json_file_list as $key => $line) {
                $splitted_file_tree = explode(' ', $line);
                $sha = preg_split('/\t/', $splitted_file_tree[2]);
                $stderr_1 = '';
                $stdout_1 = '';
                $commandString = 'git show ' . $sha[0];

                $returnCode = shellExecute($commandString, $dir, $stdout_1, $stderr_1);
                if ($returnCode != 0) {
                    fwrite(STDERR, "git show failed for channel JSON: " . trim($stderr_1) . PHP_EOL);
                    continue;
                }
                try {
                    $channel_info = json_decode(trim($stdout_1), true);
                } catch (Exception $e) {
                    $channel_info = array();
                    fwrite(STDERR, "JSON parse error: " . $e->getMessage() . PHP_EOL);
                }

                if (is_array($channel_info)) {
                    foreach ($channel_info as $k => $val) {
                        $str_split = explode("ChannelCount", $k);
                        if (count($str_split) > 1) {
                            if ($str_split[0] == 'MEGREF') {
                                $megref_split = explode("REF", $str_split[0]);
                                if ($val > 0) {
                                    $c_name = $megref_split[0] . ' REF Channels';
                                    $channel_counts[$c_name] = $val;
                                    $channel_values[] = array($dir_name, $c_name, $val);
                                }
                            } else {
                                if ($val > 0) {
                                    $c_name = $str_split[0] . ' Channels';
                                    $channel_counts[$c_name] = $val;
                                    $channel_values[] = array($dir_name, $c_name, $val);
                                }
                            }
                        }
                    }
                }

                if (!empty($channel_counts)) {
                    break;
                }
            }
        }

        if (empty($channel_counts)) {
            if (!empty($tsv_file_list)) {
                foreach ($tsv_file_list as $key => $line) {
                    $splitted_file_tree = explode(' ', $line);
                    $sha = preg_split('/\t/', $splitted_file_tree[2]);
                    $stderr_1 = '';
                    $stdout_1 = '';
                    $commandString = 'git show ' . $sha[0];
                    $returnCode = shellExecute($commandString, $dir, $stdout_1, $stderr_1);
                    if ($returnCode != 0) {
                        fwrite(STDERR, "git show failed for channel TSV: " . trim($stderr_1) . PHP_EOL);
                        continue;
                    }
                    $tsv_lines = explode("\n", trim($stdout_1));
                    $rows = [];
                    foreach ($tsv_lines as $tsv_line) {
                        if (strpos($tsv_line, "\t") !== false) {
                            $rows[] = str_getcsv($tsv_line, "\t");
                        } else {
                            $rows[] = str_getcsv($tsv_line, " ");
                        }
                    }

                    $headers = array_shift($rows);
                    $typeIndex = array_search("type", $headers);
                    $statusIndex = array_search("status", $headers);
                    $typeCounts = [];

                    if (!empty($typeIndex)) {
                        foreach ($rows as $row) {
                            $type = $row[$typeIndex];
                            $type = strtoupper($type);
                            if (in_array($type, ["MISC", "SYSCLOCK", "OTHER", "DAC", "ADC", "N/A",
                                "HLU", "FITERR", "AUDIO", "GSR", "RESP", "PPG", "TEMP", "AUX", "UNKNOWN",
                                "DIGITAL TRIGGER", "OTHER TRIGGER", "USERREPORT", "METADATA", "ABP",
                                "REPONSE", "STIMULI", "RESPONSE", "CVP", "ICP", "TEMP RE", "PUPIL",
                                "MEGOTHER", "REF"])) {
                                $type = "Misc Channels";
                            } elseif (in_array($type, ["MEGMAG", "MEGGRAD", "MEGGRADPLANAR", "MEGGRADAXIAL",
                                "MEGPLANAR"])) {
                                $type = "MEG Channels";
                            } elseif ($type === "TRIG") {
                                $type = "Trigger Channels";
                            } elseif (in_array($type, ["HEOG", "VEOG"])) {
                                $type = "EOG Channels";
                            } elseif (in_array($type, ["MEGREFMAG", "MEGREFGRADAXIAL"])) {
                                $type = "MEG REF Channels";
                            } elseif (in_array($type, ["ECG mV"])) {
                                $type = "ECG Channels";
                            } elseif (in_array($type, ["ECOG FRONTAL LEFT", "ECOG FRONTAL RIGHT", "ECOG PARTIAL RIGHT",
                                "ECOG CENTRAL LEFT","ECOG CENRAL RIGHT", "ECOG TEMPORAL LEFT",
                                "ECOG TEMPORAL RIGHT","ECOG OCCIP LEFT","ECOG OCCIP RIGHT",
                                "ETHG RTN","ETHG LD NUCLEUS"])) {
                                $type = "EEG Channels";
                            } else {
                                $type = $type . " Channels";
                            }
                            if (isset($typeCounts[$type])) {
                                $typeCounts[$type]++;
                            } else {
                                $typeCounts[$type] = 1;
                            }
                        }
                    }

                    foreach ($typeCounts as $type => $count) {
                        $channel_counts[$type] = $count;
                        $channel_values[] = array($dir_name, $type, $count);
                    }

                    if (!empty($channel_counts)) {
                        break;
                    }
                }
            } else {
                if ($tsv_file) {
                    $channel_counts = [];
                    $channel_values = [];
                }
            }
        }
    }

    return array($channel_counts, $channel_values);
}

/**
 * @throws Exception
 */
function get_actual_dataset_size($data_storage, $dataset_id, $zip_dir='')
{
    $costBegin = microtime(true);
    if (!empty($zip_dir)) {
        $zip_dir = $data_storage . '/' . $zip_dir . '/' . $dataset_id;
    } else {
        $zip_dir = $data_storage . '/' . $dataset_id;
    }
    $commandString = 'du -s ' . $data_storage . '/' . $dataset_id . ' | cut -f 1; du ' .
        $zip_dir . '.zip | cut -f 1';

    $stdout_2 = '';
    $stderr_2 = '';
    $result = array();
    $returnCode = shellExecute($commandString, $data_storage, $stdout_2, $stderr_2);
    if ($returnCode != 0) {
        fwrite(STDERR, "Dataset size calculation failed: " . trim($stderr_2) . PHP_EOL);
    } else {
        $result = preg_split("/\r\n|\r|\n/", trim($stdout_2));
    }
    $costEnd = microtime(true);
    $cost = round($costEnd - $costBegin, 3);

    return array($result, $cost);
}

/**
 * @throws Exception
 */
function get_file_metadata_for_targeted_datasets($work_dir,
                                                 $specific_datasets,
                                                 $data_storage)
{

    if (!file_exists($work_dir)) {
        fwrite(STDERR, "Directory not found: $work_dir" . PHP_EOL);
        exit(1);
    }

    $file_csv_file      = $work_dir . '/file_metadata.csv';
    $channel_csv_file   = $work_dir . '/channel_count.csv';
    $hedversion_csv_file= $work_dir . '/hed_version.csv';

    // Normalize $specific_datasets to an array of unique, non-empty IDs (e.g., ds004855, nm000104)
    if (!is_array($specific_datasets)) {
        $specific_datasets = [$specific_datasets];
    }
    $specific_datasets = array_values(array_unique(array_filter(array_map('trim', $specific_datasets), fn($v)=>$v!=='')));

    $values = [];
    $channel_data = [];
    $hed_version = [];

    foreach ($specific_datasets as $dataset_id) {
        $dir = rtrim($data_storage, '/') . '/' . $dataset_id;

        if (!is_dir($dir)) {
            echo "  Skipping $dataset_id: directory not found" . PHP_EOL;
            continue;
        }
        if (!file_exists("$dir/.git")) {
            fwrite(STDERR, "  Warning: $dir/.git does not exist" . PHP_EOL);
        }

        echo "  Processing $dataset_id..." . PHP_EOL;

        // HED metadata
        list($HEDAnnotation, $HEDVersion) = getHEDdata($dir);

        // Git metadata
        $git_tag = get_tag($dir);
        $git_remote_tag = get_remote_tag($dir, $dataset_id);
        $hed_version[] = [$dataset_id, $HEDVersion, $HEDAnnotation, $git_tag, $git_remote_tag];

        // File/run/event/channel metrics
        $file_formats = get_file_formats($dir);
        $run_count    = get_runs_count($dir);
        $event_count  = get_events_count($dir);

        list($channel_counts, $channel_values) = get_channel_count_new($dir);
        $json_channel_count = !empty($channel_counts) ? json_encode($channel_counts) : '';

        // Sizes (actual vs zip)
        list($actual_size, $elapsed_time) = get_actual_dataset_size($data_storage, $dataset_id, "zip_files");
        $actual_file_size = -1;
        $zip_file_size    = -1;
        if (!empty($actual_size)) {
            if (isset($actual_size[0])) $actual_file_size = (int)$actual_size[0];
            if (isset($actual_size[1])) $zip_file_size    = (int)$actual_size[1];
        }

        $values[] = [
            $dataset_id,
            $json_channel_count,
            $run_count,
            implode(', ', $file_formats),
            '',
            $event_count,
            $actual_file_size,
            $zip_file_size
        ];

        // Accumulate per-channel rows
        $channel_data = array_merge($channel_data, $channel_values);
    }

    // Persist CSVs
    if (!empty($values)) {
        $header = ["id", "channel_counts", "runs_session", "file_formats", "data_pipeline", "event_count", "total_actual_file_size", "zip_file_size"];
        save_to_csv_file($file_csv_file, $header, $values);
    }

    if (!empty($channel_data)) {
        $header = ["id", "name", "count"];
        save_to_csv_file($channel_csv_file, $header, $channel_data);
    }

    if (!empty($hed_version)) {
        $header = ["id", "hed_version", "hed_annotation", "git_local_tag", "git_remote_tag"];
        save_to_csv_file($hedversion_csv_file, $header, $hed_version);
    }
}

function get_array_metadata($data)
{
    $header = get_dataset_header();
    return array_combine($header, $data);
}

function get_hed_versions($hedversion_csv_file) {
    $hed_versions = array();
    if (file_exists($hedversion_csv_file)) {
        $csvFile = fopen($hedversion_csv_file, 'rb');
        fgetcsv($csvFile);
        while (($getData = fgetcsv($csvFile, 10000, ",")) !== FALSE) {
            $hed_versions[$getData[0]] = [$getData[1], $getData[2]];
        }
        fclose($csvFile);
    }
    return $hed_versions;
}

/**
 * Insert the dataset metadata from CSV files into the NEMAR API.
 *
 * @param string $work_dir  Path to the directory containing the CSV files
 * @throws Exception
 */
function insert_dataset($work_dir)
{
    // Set memory limit to 256 megabytes
    ini_set('memory_limit', '1024M');

    $costBegin = microtime(TRUE);
    $tokens = get_access_token();
    if (count($tokens) > 0) {
        if (!file_exists($work_dir)) {
            fwrite(STDERR, "Directory not found: $work_dir" . PHP_EOL);
            exit(1);
        }

        $openneuro_csv_file = $work_dir . '/insert_openneuro_data.csv';
        $besides_csv_file = $work_dir . '/insert_openneuro_supplementary_dataset.csv';
        $file_csv_file = $work_dir . '/file_metadata.csv';
        $channel_csv_file = $work_dir . '/channel_count.csv';
        $hedversion_csv_file = $work_dir . '/hed_version.csv';
        $hed_versions = get_hed_versions($hedversion_csv_file);

        if (file_exists($openneuro_csv_file)) {
            $csvFile = fopen($openneuro_csv_file, 'rb');
            fgetcsv($csvFile);
            while (($getData = fgetcsv($csvFile, 100000, ",")) !== FALSE) {
                $entry = get_array_metadata($getData);
                if (isset($hed_versions[$entry["id"]])) {
                    $hed_data = $hed_versions[$entry["id"]];
                    $entry["HEDVersion"] = $hed_data[0];
                    $entry["hedAnnotation"] = $hed_data[1];
                }
                foreach ($tokens as $token) {
                    $post_data = array($token["key_name"] => $token['access_token'],
                        "table_name" => "dataexplorer_dataset", "entry" => $entry);
                    $result = CallAPI("POST", $token['api_url'], $post_data);
                }
            }
            fclose($csvFile);
        } else {
            fwrite(STDERR, "File not found: $openneuro_csv_file" . PHP_EOL);
        }

        if (file_exists($file_csv_file)) {
            $csvFile = fopen($file_csv_file, 'rb');
            fgetcsv($csvFile);
            while (($getData = fgetcsv($csvFile, 10000, ",")) !== FALSE) {
                $value = array();
                $value['id'] = $getData[0];
                $value["channel_counts"] = $getData[1];
                $value["runs_session"] = $getData[2];
                $value["file_formats"] = $getData[3];
                $value["data_pipeline"] = $getData[4];
                $value["event_count"] = $getData[5];
                $value["total_actual_file_size"] = $getData[6];
                $value["zip_file_size"] = $getData[7];

                foreach ($tokens as $token) {
                    $post_data = array($token["key_name"] => $token['access_token'],
                        "table_name" => "dataexplorer_extra_dataset", "entry" => $value);
                    $result = CallAPI("POST", $token['api_url'], $post_data);
                }
            }
            fclose($csvFile);
        } else {
            fwrite(STDERR, "File not found: $file_csv_file" . PHP_EOL);
        }

        if (file_exists($channel_csv_file)) {
            $csvFile = fopen($channel_csv_file, 'rb');
            fgetcsv($csvFile);
            while (($getData = fgetcsv($csvFile, 10000, ",")) !== FALSE) {
                $value = array();
                $value['id'] = $getData[0];
                $value["name"] = $getData[1];
                $value["count"] = $getData[2];

                foreach ($tokens as $token) {
                    $post_data = array($token["key_name"] => $token['access_token'],
                        "table_name" => "dataexplorer_dataset_channel_count", "entry" => $value);
                    $result = CallAPI("POST", $token['api_url'], $post_data);
                }
            }
            fclose($csvFile);
        } else {
            fwrite(STDERR, "File not found: $channel_csv_file" . PHP_EOL);
        }

        if (file_exists($besides_csv_file)) {
            $csvFile = fopen($besides_csv_file, 'rb');
            fgetcsv($csvFile);
            while (($getData = fgetcsv($csvFile, 100000000, ",")) !== FALSE) {
                $value = array();
                $value['id'] = $getData[0];
                $value["latestSnapshot_created"] = $getData[1];
                $value["description_name"] = $getData[2];
                $value["primaryModality"] = $getData[3];
                $value["secondaryModalities"] = $getData[4];
                $value["issues"] = $getData[5];
                $value["git_local_tag"] = $getData[6];
                $value["git_remote_tag"] = $getData[7];

                if (isset($hed_versions[$value["id"]])) {
                    if (isset($hed_versions[$value["id"]][3]) && isset($hed_versions[$value["id"]][4])) {
                        $value["git_local_tag"] = $hed_versions[$value["id"]][3];
                        $value["git_remote_tag"] = $hed_versions[$value["id"]][4];
                    }
                }

                foreach ($tokens as $token) {
                    $post_data = array($token["key_name"] => $token['access_token'],
                        "table_name" => "dataexplorer_supplementary_dataset", "entry" => $value);
                    CallAPI("POST", $token['api_url'], $post_data);
                }
            }
            fclose($csvFile);
        } else {
            fwrite(STDERR, "File not found: $besides_csv_file" . PHP_EOL);
        }

    } else {
        fwrite(STDERR, "No access tokens available." . PHP_EOL);
        exit(1);
    }
}

/**
 * Delete all of specified datasets
 *
 * @param $datasets
 * @return void
 */
function delete_all($datasets) {
    $tokens = get_access_token();
    $table_names = ['dataexplorer_dataset',
        'dataexplorer_extra_dataset',
        'dataexplorer_dataset_channel_count',
        'dataexplorer_supplementary_dataset'];
    foreach ($datasets as $dataset) {
        foreach ($tokens as $token) {
            foreach ($table_names as $t_name) {
                $post_data = [$token["key_name"] => $token['access_token'],
                    "table_name" => $t_name, "dataset_id" => $dataset];
                CallAPI("DELETE", $token['api_url'] . '/delete', $post_data, false);
            }
        }
    }
}

function generate_dataset_for_metadata_dir_from_json(string $json_path)
{
    if (!is_file($json_path)) {
        throw new Exception("JSON not found: {$json_path}");
    }
    $raw = file_get_contents($json_path);
    $j = json_decode($raw, true);
    if (!is_array($j)) {
        throw new Exception("Invalid JSON in {$json_path}");
    }

    // The uploaded schema is { "entry": { "0": { ...fields... } } }
    $e = [];
    if (isset($j['entry']) && is_array($j['entry'])) {
        // grab first element whether key is "0" or something else
        $first = reset($j['entry']);
        if (is_array($first)) {
            $e = $first;
        }
    }
    if (!$e) {
        throw new Exception("No entry payload found in {$json_path}");
    }

    // Helpers
    $toIsoZ = function (?string $s) {
        if (!$s) return '';
        $ts = strtotime($s);
        if ($ts === false) return '';
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    };
    $normalizeList = function ($v) {
        // Accept array or <br/> delimited string; return " ===NEMAR-SEP=== " joined string
        if (is_array($v)) {
            $items = $v;
        } else {
            // split on <br/> / <br> / newline / semicolon
            $items = preg_split('/<br\s*\/?>|\r\n|\n|;/', (string)$v);
        }
        $items = array_map('trim', $items);
        $items = array_values(array_filter($items, fn($x) => $x !== ''));
        return $items ? implode(' ===NEMAR-SEP=== ', $items) : '';
    };

    // Map fields from JSON (use sensible defaults)
    $dataset_id = (string)($e['id'] ?? '');
    $created_iso = $toIsoZ($e['created'] ?? '');
    $publish_iso = $toIsoZ($e['publishDate'] ?? ($e['created'] ?? ''));
    $uploader = (string)($e['uploader'] ?? '');
    $latestSnap = (string)($e['latestSnapshot'] ?? '');
    $description_name = (string)($e['name'] ?? '');
    $onBrainlife = (int)($e['onBrainlife'] ?? 0);
    $sessionsNum = (int)($e['sessionsNum'] ?? 0);
    $file_size_num = (int)($e['file_size'] ?? 0);
    $file_size = (string)($e['byte_size_format'] ?? '');
    $totalFiles = (int)($e['totalFiles'] ?? 0);
    $participants = (int)($e['participants'] ?? 0);
    $age_min = (int)($e['age_min'] ?? 0);
    $age_max = (int)($e['age_max'] ?? 0);
    $BIDSVersion = (string)($e['BIDSVersion'] ?? '');
    $License = (string)($e['License'] ?? '');
    $Authors = (string)($e['Authors'] ?? '');
    $Acknowledgements = (string)($e['Acknowledgements'] ?? '');
    $HowToAcknowledge = (string)($e['HowToAcknowledge'] ?? '');
    $funding_string = $normalizeList($e['Funding'] ?? '');
    $reference_string = $normalizeList($e['ReferencesAndLinks'] ?? '');
    $DatasetDOI = (string)($e['DatasetDOI'] ?? '');
    $ethicsapprovals_string = $normalizeList($e['EthicsApprovals'] ?? '');
    $tasks_string = (string)($e['tasks'] ?? '');
    $HEDVersion = (string)($e['HEDVersion'] ?? '');
    $modalities_string = (string)($e['modalities'] ?? '');
    $readme = (string)($e['readme'] ?? '');
    $is_dataset = 1;
    $is_processed = (int)($e['processed'] ?? 0);
    $HEDAnnotation = (int)($e['hedAnnotation'] ?? 0);
    $primary_modality = $modalities_string ?: 'EEG';
    $secondary_modalities_str = '';
    $issues_json_string = "[]";
    $git_tag = '';
    $git_remote_tag = '';

    $entry = [
        $dataset_id,
        $created_iso ?: '',
        $uploader,
        $latestSnap ?: '1.0.0',
        $description_name,
        $publish_iso ?: $created_iso,
        $onBrainlife,
        $sessionsNum,
        $file_size_num,
        $file_size,
        $totalFiles,
        $participants,
        $age_min,
        $age_max,
        $BIDSVersion,
        $License,
        $Authors,
        $Acknowledgements,
        $HowToAcknowledge,
        $funding_string,
        $reference_string,
        $DatasetDOI,
        $ethicsapprovals_string,
        $tasks_string,
        $HEDVersion,
        $modalities_string,
        $readme,
        $is_dataset,
        $is_processed,
        $HEDAnnotation
    ];

    $entry_besides = [
        $dataset_id,
        $created_iso ?: $publish_iso,
        $description_name,
        $primary_modality,
        $secondary_modalities_str,
        $issues_json_string,
        $git_tag,
        $git_remote_tag
    ];

    return [$participants, $file_size_num, $entry, $entry_besides];
}

/**
 * @throws Exception
 */
function update_datasets_for_metadata_dir($specific_datasets,
                         $data_storage,
                         $metadata_dir)
{
    date_default_timezone_set('America/Los_Angeles');
    $today = date("YmdHis");
    $work_dir = getcwd() . '/update_log_' . $today;
    echo "Output directory: $work_dir" . PHP_EOL;
    if (!mkdir($work_dir, 0777, TRUE)) {
        fwrite(STDERR, "Failed to create directory: $work_dir" . PHP_EOL);
        exit(1);
    }

    $insert_csv_file = $work_dir . '/insert_openneuro_data.csv';
    $insert_besides_csv_file = $work_dir . '/insert_openneuro_supplementary_dataset.csv';

    $values = [];
    $besides_values = [];

    foreach ($specific_datasets as $s_dataset) {
        echo "Reading metadata for $s_dataset..." . PHP_EOL;
        list(, , $entry, $entry_besides) =
            generate_dataset_for_metadata_dir_from_json($metadata_dir . '/' . $s_dataset . '.json');
        $values[] = $entry;
        $besides_values[] = $entry_besides;
    }

    if (!empty($values)) {
        echo "Saving CSV files..." . PHP_EOL;
        $header = get_dataset_header();
        save_to_csv_file($insert_csv_file, $header, $values);
        $besides_header = get_supplementary_dataset_header();
        save_to_csv_file($insert_besides_csv_file, $besides_header, $besides_values);
    }

    echo PHP_EOL . "Collecting file metadata..." . PHP_EOL;
    get_file_metadata_for_targeted_datasets($work_dir, $specific_datasets, $data_storage);

    echo PHP_EOL . "Generating access token..." . PHP_EOL;
    generate_access_token();

    echo "Deleting existing records..." . PHP_EOL;
    delete_all($specific_datasets);

    echo "Inserting new records..." . PHP_EOL;
    insert_dataset($work_dir);

    echo PHP_EOL . "Done. Processed " . count($specific_datasets) . " dataset(s)." . PHP_EOL;

}

// Main entry point
$val = getopt("", ["data_storage::", "metadata_dir::", "datasets:"]);

if (!isset($val['datasets']) || !isset($val['data_storage']) || !isset($val['metadata_dir'])) {
    fwrite(STDERR, "Missing required options: --datasets, --data_storage, --metadata_dir" . PHP_EOL);
    fwrite(STDERR, "Usage: php data_sync_process_devel.php --data_storage=<path> --metadata_dir=<path> --datasets <ids>" . PHP_EOL);
    exit(1);
}

$target_datasets = explode(',', $val['datasets']);
try {
    update_datasets_for_metadata_dir($target_datasets, $val['data_storage'], $val['metadata_dir']);
} catch (Exception $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
