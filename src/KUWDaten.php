<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of KUWDaten
 *
 * @author andre
 */
class KUWDaten {
    private $startDate;
    private $endTime;
    private $classTitle;
    private $title;
    private $location;
    private $remarks;
    private $uid;
    private $isCanceled= false;
    private $isEntryFromParents= false;
    
    public function setStartDate(\DateTime $startDate)
    {
        $this->startDate= $startDate;
    }
    
    public function getStartDate() : \DateTime
    {
        return $this->startDate;
    }

    public function setEndTime(string $endTime)
    {
        $this->endTime= $endTime;
    }
    
    public function getEndTime(): ?string
    {
        return $this->endTime;
    }
    
    /** The end time filled in, if it is a valid time after the start */
    public function getEndDateTime(): ?\DateTime
    {
        // Understands 9:15, 11.00 and "11:00 Uhr", but not free text like "2 Std"
        if (!preg_match('/^\s*([01]?\d|2[0-3])[:.]([0-5]\d)(\s*Uhr)?\s*$/i', (string) $this->endTime, $matches))
        {
            return null;
        }
        $retVal= clone $this->getStartDate();
        $retVal->setTime((int) $matches[1], (int) $matches[2]);
        return $retVal > $this->getStartDate() ? $retVal : null;
    }
    
    public function setTitle(string $title)
    {
        $this->title= $title;
    }
    
    public function getTitle(): ?string
    {
        return $this->title;
    }
    
    public function setClassTitle(string $classTitle)
    {
        $this->classTitle= $classTitle;
    }
    
    public function getClassTitle(): ?string
    {
        return $this->classTitle;
    }
    
    public function setLocation(string $location)
    {
        $this->location= $location;
    }
    
    public function getLocation(): ?string
    {
        return $this->location;
    }
    
    public function setRemarks(string $remarks)
    {
        $this->remarks= $remarks;
    }
    
    public function getRemarks(): ?string
    {
        return $this->remarks;
    }
    
    public function setIsCanceled(bool $isCanceled)
    {
        $this->isCanceled= $isCanceled;
    }
    
    public function isCanceled() :bool
    {
        return $this->isCanceled;
    }
    
    public function isEntryFromParents() :bool
    {
        return $this->isEntryFromParents;
    }
    
    public function setIsEntryFromParents(bool $isEntryFromParents)
    {
        $this->isEntryFromParents= $isEntryFromParents;
    }
    
    public function setUID(string $uid)
    {
        $this->uid= $uid;
    }
    
    public function getUID() : string
    {
        return $this->uid;
    }

    /** Plain data for the cache */
    public function toArray(): array
    {
        return [
            'uid' => $this->uid,
            'startDate' => $this->startDate->format(\DateTime::ATOM),
            'endTime' => $this->endTime,
            'classTitle' => $this->classTitle,
            'title' => $this->title,
            'location' => $this->location,
            'remarks' => $this->remarks,
            'isCanceled' => $this->isCanceled,
            'isEntryFromParents' => $this->isEntryFromParents,
        ];
    }

    public static function fromArray(array $data): KUWDaten
    {
        $entry= new KUWDaten();
        $entry->uid= $data['uid'];
        $entry->startDate= new \DateTime($data['startDate']);
        $entry->endTime= $data['endTime'];
        $entry->classTitle= $data['classTitle'];
        $entry->title= $data['title'];
        $entry->location= $data['location'];
        $entry->remarks= $data['remarks'];
        $entry->isCanceled= $data['isCanceled'];
        $entry->isEntryFromParents= $data['isEntryFromParents'];
        return $entry;
    }
}
