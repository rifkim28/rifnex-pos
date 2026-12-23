<?php

if (!function_exists('rifnex_pos_icon')) {

    function rifnex_pos_icon($name)
    {
        $file = RIFNEX_POS_PATH . 'assets/icons/' . sanitize_file_name($name) . '.svg';

        if (file_exists($file)) {
            echo file_get_contents($file);
        }
    }

}