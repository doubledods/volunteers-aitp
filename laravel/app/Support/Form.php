<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Minimal stand-in for laravelcollective/html's Form facade.
 * The views only ever call Form::open() and Form::close(), with the
 * options 'url', 'class' and 'files', so that is all this supports.
 */
class Form
{
    public static function open(array $options = [])
    {
        $action = isset($options['url']) ? url($options['url']) : url()->current();

        $attributes = 'method="POST" action="' . e($action) . '" accept-charset="UTF-8"';

        if (!empty($options['class'])) {
            $attributes .= ' class="' . e($options['class']) . '"';
        }

        if (!empty($options['files'])) {
            $attributes .= ' enctype="multipart/form-data"';
        }

        return new HtmlString('<form ' . $attributes . '>' . csrf_field());
    }

    public static function close()
    {
        return new HtmlString('</form>');
    }
}
