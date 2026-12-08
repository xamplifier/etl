<?php
namespace Xamplifier\Etl\Extractor;

use \stdClass;

/**
 * XML parser
 */
class Xml
{
    protected $result;

    public function __construct(?string $filename = null)
    {
        $this->result = new stdClass;
        if ($filename !== null) {
            file_get_contents($filename);
        }
        $this->setData();
    }

    public function setData() :void
    {
        //code omitted
    }

    public function getData() :stdClass
    {
        return $this->result;
    }
}
